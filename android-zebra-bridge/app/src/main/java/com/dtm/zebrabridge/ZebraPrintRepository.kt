package com.dtm.zebrabridge

import android.util.Base64
import android.webkit.CookieManager
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL

data class ZebraReceiptPayload(
    val copies: Int,
    val content: ByteArray,
    val fallbackUrl: String,
    val printerModel: String
)

object ZebraPrintRepository {

    fun fetchReceipt(paymentId: String): ZebraReceiptPayload {
        val baseUrl = BuildConfig.APP_BASE_URL.trimEnd('/')
        val requestUrl = "$baseUrl/payments/thermal/zebra/$paymentId"
        val cookieManager = CookieManager.getInstance()
        val url = URL(requestUrl)
        val connection = (url.openConnection() as HttpURLConnection).apply {
            requestMethod = "GET"
            setRequestProperty("Accept", "application/json")
            setRequestProperty("X-Requested-With", "XMLHttpRequest")
            cookieManager.getCookie(baseUrl)?.let { cookie ->
                setRequestProperty("Cookie", cookie)
            }
            connectTimeout = 15000
            readTimeout = 15000
        }

        return try {
            val code = connection.responseCode
            val stream = if (code in 200..299) connection.inputStream else connection.errorStream
            val rawBody = stream?.bufferedReader()?.use { it.readText() }.orEmpty()

            if (code !in 200..299) {
                throw IllegalStateException("Respuesta $code del servidor Zebra")
            }

            val json = JSONObject(rawBody)
            val content = Base64.decode(json.getString("content"), Base64.DEFAULT)

            ZebraReceiptPayload(
                copies = json.optInt("copies", 1).coerceAtLeast(1),
                content = content,
                fallbackUrl = json.optString("fallback_url"),
                printerModel = json.optString("printer_model")
            )
        } finally {
            connection.disconnect()
        }
    }
}
