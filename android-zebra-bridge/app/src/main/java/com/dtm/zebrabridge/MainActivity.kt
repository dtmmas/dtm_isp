package com.dtm.zebrabridge

import android.Manifest
import android.annotation.SuppressLint
import android.content.ActivityNotFoundException
import android.content.Intent
import android.content.pm.PackageManager
import android.content.res.ColorStateList
import android.os.Build
import android.os.Bundle
import android.view.View
import android.webkit.CookieManager
import android.webkit.DownloadListener
import android.webkit.MimeTypeMap
import android.webkit.WebChromeClient
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.EditText
import android.widget.ImageView
import android.widget.TextView
import androidx.activity.OnBackPressedCallback
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.content.edit
import androidx.core.net.toUri
import com.google.android.material.button.MaterialButton
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.android.material.progressindicator.LinearProgressIndicator

class MainActivity : AppCompatActivity() {

    enum class StatusType {
        READY,
        LOADING,
        ERROR
    }

    private lateinit var webView: WebView
    private lateinit var statusView: TextView
    private lateinit var statusDot: ImageView
    private lateinit var retryButton: MaterialButton
    private lateinit var settingsButton: MaterialButton
    private lateinit var progressBar: LinearProgressIndicator

    private val permissionsLauncher = registerForActivityResult(
        ActivityResultContracts.RequestMultiplePermissions(),
    ) { results ->
        val denied = results.filterValues { granted -> !granted }.keys
        if (denied.isEmpty()) {
            updateStatus(getString(R.string.status_ready), StatusType.READY)
        } else {
            updateStatus(
                getString(R.string.status_permissions_missing, denied.joinToString()),
                StatusType.ERROR,
            )
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        webView = findViewById(R.id.mainWebView)
        statusView = findViewById(R.id.statusTextView)
        statusDot = findViewById(R.id.statusDot)
        retryButton = findViewById(R.id.retryButton)
        settingsButton = findViewById(R.id.settingsButton)
        progressBar = findViewById(R.id.progressBar)

        configureWebView()
        configureBackNavigation()

        retryButton.setOnClickListener {
            webView.loadUrl(BuildConfig.APP_BASE_URL)
        }

        settingsButton.setOnClickListener {
            showPrinterSettingsDialog()
        }

        findViewById<View>(R.id.statusContainer).setOnClickListener {
            showPrinterSettingsDialog()
        }

        requestBluetoothPermissionsIfNeeded()
        webView.loadUrl(BuildConfig.APP_BASE_URL)
    }

    private fun configureBackNavigation() {
        onBackPressedDispatcher.addCallback(
            this,
            object : OnBackPressedCallback(enabled = true) {
                override fun handleOnBackPressed() {
                    if (webView.canGoBack()) {
                        webView.goBack()
                    } else {
                        isEnabled = false
                        onBackPressedDispatcher.onBackPressed()
                    }
                }
            }
        )
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun configureWebView() {
        CookieManager.getInstance().setAcceptCookie(true)
        CookieManager.getInstance().setAcceptThirdPartyCookies(webView, true)

        webView.settings.javaScriptEnabled = true
        webView.settings.domStorageEnabled = true
        webView.settings.allowFileAccess = false
        webView.settings.allowContentAccess = false

        webView.addJavascriptInterface(
            ZebraBridgeInterface(this),
            "AndroidZebraBridge"
        )

        webView.webChromeClient = object : WebChromeClient() {
            override fun onProgressChanged(view: WebView?, newProgress: Int) {
                if ((newProgress in 1..99)) {
                    progressBar.visibility = View.VISIBLE
                    progressBar.setProgressCompat(newProgress, true)
                } else {
                    progressBar.visibility = View.GONE
                }
            }
        }

        webView.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                val url = request?.url?.toString().orEmpty()

                if (shouldOpenExternally(url, request?.requestHeaders?.get("Accept").orEmpty())) {
                    openExternalUrl(url)
                    return true
                }

                return false
            }

            override fun onPageFinished(view: WebView?, url: String?) {
                super.onPageFinished(view, url)
                injectBridgeScript()
            }
        }

        webView.setDownloadListener(
            DownloadListener { url, _, contentDisposition, mimeType, _ ->
                if (url.isNullOrBlank()) {
                    return@DownloadListener
                }

                if (shouldOpenExternally(url, mimeType.orEmpty(), contentDisposition.orEmpty())) {
                    openExternalUrl(url)
                }
            }
        )
    }

    private fun injectBridgeScript() {
        val script = """
            (function () {
                window.DTMZebraBridge = window.DTMZebraBridge || {
                    printPayment: function(paymentId) {
                        if (window.AndroidZebraBridge && paymentId) {
                            window.AndroidZebraBridge.printPayment(String(paymentId));
                            return true;
                        }
                        return false;
                    },
                    setPrinterMacAddress: function(macAddress) {
                        if (window.AndroidZebraBridge && macAddress) {
                            window.AndroidZebraBridge.setPrinterMacAddress(String(macAddress));
                        }
                    },
                    getPrinterMacAddress: function() {
                        if (window.AndroidZebraBridge) {
                            return window.AndroidZebraBridge.getPrinterMacAddress();
                        }
                        return "";
                    }
                };
            })();
        """.trimIndent()

        webView.evaluateJavascript(script, null)
    }

    fun printPayment(paymentId: String) {
        updateStatus(getString(R.string.status_loading, paymentId), StatusType.LOADING)

        Thread {
            try {
                val payload = ZebraPrintRepository.fetchReceipt(paymentId)
                val printerMac = resolvePrinterMac()

                repeat(payload.copies.coerceAtLeast(1)) {
                    ZebraPrinterClient.print(printerMac, payload.content)
                }

                runOnUiThread {
                    updateStatus(
                        getString(
                            R.string.status_printed,
                            payload.printerModel.ifBlank { "Zebra" }
                        ),
                        StatusType.READY
                    )
                }
            } catch (exception: Exception) {
                runOnUiThread {
                    updateStatus(
                        getString(
                            R.string.status_error,
                            exception.message ?: getString(R.string.status_error_unknown)
                        ),
                        StatusType.ERROR
                    )
                }
            }
        }.start()
    }

    fun setPrinterMacAddress(macAddress: String) {
        getSharedPreferences(PREFS_NAME, MODE_PRIVATE).edit {
            putString(KEY_PRINTER_MAC, macAddress.trim())
        }

        updateStatus(getString(R.string.status_printer_saved, macAddress.trim()), StatusType.READY)
    }

    fun getPrinterMacAddress(): String {
        return getSharedPreferences(PREFS_NAME, MODE_PRIVATE)
            .getString(KEY_PRINTER_MAC, BuildConfig.PRINTER_MAC_ADDRESS)
            .orEmpty()
    }

    private fun resolvePrinterMac(): String {
        val mac = getPrinterMacAddress().ifBlank { BuildConfig.PRINTER_MAC_ADDRESS }.trim()

        if (mac.isBlank()) {
            throw IllegalStateException(getString(R.string.error_printer_mac_missing))
        }

        return mac
    }

    private fun requestBluetoothPermissionsIfNeeded() {
        val requiredPermissions = buildList {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
                add(Manifest.permission.BLUETOOTH_CONNECT)
                add(Manifest.permission.BLUETOOTH_SCAN)
            } else {
                add(Manifest.permission.ACCESS_FINE_LOCATION)
            }
        }.filter { permission ->
            ContextCompat.checkSelfPermission(this, permission) != PackageManager.PERMISSION_GRANTED
        }

        if (requiredPermissions.isNotEmpty()) {
            permissionsLauncher.launch(requiredPermissions.toTypedArray())
        } else {
            updateStatus(getString(R.string.status_ready), StatusType.READY)
        }
    }

    private fun updateStatus(message: String, type: StatusType = StatusType.READY) {
        runOnUiThread {
            statusView.text = message
            val colorRes = when (type) {
                StatusType.READY -> R.color.status_ready
                StatusType.LOADING -> R.color.status_busy
                StatusType.ERROR -> R.color.status_error
            }
            statusDot.imageTintList = ColorStateList.valueOf(
                ContextCompat.getColor(this, colorRes)
            )
        }
    }

    private fun showPrinterSettingsDialog() {
        val currentMac = getPrinterMacAddress()
        val input = EditText(this).apply {
            hint = getString(R.string.dialog_printer_hint)
            setText(currentMac)
            isSingleLine = true
            val padding = (16 * resources.displayMetrics.density).toInt()
            setPadding(padding, padding, padding, padding)
        }

        MaterialAlertDialogBuilder(this)
            .setTitle(R.string.dialog_printer_title)
            .setMessage(R.string.dialog_printer_message)
            .setView(input)
            .setPositiveButton(R.string.dialog_save) { _, _ ->
                val newMac = input.text.toString().trim()
                setPrinterMacAddress(newMac)
            }
            .setNegativeButton(R.string.dialog_cancel, null)
            .show()
    }

    private fun shouldOpenExternally(
        url: String,
        mimeType: String = "",
        contentDisposition: String = ""
    ): Boolean {
        val normalizedUrl = url.lowercase()
        val normalizedMime = mimeType.lowercase()
        val normalizedDisposition = contentDisposition.lowercase()
        val extension = MimeTypeMap.getFileExtensionFromUrl(url).lowercase()

        return normalizedMime.contains("pdf") ||
            normalizedDisposition.contains(".pdf") ||
            extension == "pdf" ||
            normalizedUrl.contains(".pdf")
    }

    private fun openExternalUrl(url: String) {
        try {
            val intent = Intent(Intent.ACTION_VIEW, url.toUri()).apply {
                addCategory(Intent.CATEGORY_BROWSABLE)
            }

            startActivity(intent)
            updateStatus(getString(R.string.status_opening_external), StatusType.READY)
        } catch (_: ActivityNotFoundException) {
            updateStatus(
                getString(R.string.status_error, getString(R.string.status_no_pdf_viewer)),
                StatusType.ERROR
            )
        }
    }

    companion object {
        private const val PREFS_NAME = "zebra_bridge_prefs"
        private const val KEY_PRINTER_MAC = "printer_mac"
    }
}
