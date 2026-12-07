package com.dtm.zebrabridge

import android.annotation.SuppressLint
import android.bluetooth.BluetoothAdapter
import java.util.UUID

object ZebraPrinterClient {

    private val sppUuid: UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB")

    @SuppressLint("MissingPermission")
    fun print(macAddress: String, content: ByteArray) {
        val adapter = BluetoothAdapter.getDefaultAdapter()
            ?: throw IllegalStateException("Bluetooth no disponible en este telefono")

        val device = adapter.getRemoteDevice(macAddress)
        adapter.cancelDiscovery()

        val socket = device.createRfcommSocketToServiceRecord(sppUuid)
        try {
            socket.connect()

            socket.outputStream.use { output ->
                output.write(content)
                output.flush()
                Thread.sleep(350)
            }
        } finally {
            socket.close()
        }
    }
}
