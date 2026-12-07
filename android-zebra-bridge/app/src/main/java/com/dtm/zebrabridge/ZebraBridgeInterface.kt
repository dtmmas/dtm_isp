package com.dtm.zebrabridge

import android.webkit.JavascriptInterface

class ZebraBridgeInterface(
    private val activity: MainActivity
) {

    @JavascriptInterface
    fun printPayment(paymentId: String) {
        activity.printPayment(paymentId)
    }

    @JavascriptInterface
    fun setPrinterMacAddress(macAddress: String) {
        activity.setPrinterMacAddress(macAddress)
    }

    @JavascriptInterface
    fun getPrinterMacAddress(): String {
        return activity.getPrinterMacAddress()
    }
}
