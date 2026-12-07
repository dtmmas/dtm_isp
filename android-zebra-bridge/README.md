# Android Zebra Bridge

Puente Android para imprimir recibos desde el sistema Laravel hacia una Zebra ZQ320 por Bluetooth Classic.

## Flujo

1. La app abre el sistema web en un `WebView`.
2. El sistema llama `window.DTMZebraBridge.printPayment(paymentId)`.
3. Android consume `GET /payments/thermal/zebra/{payment}`.
4. Laravel responde CPCL en `base64`.
5. La app envía el contenido a la Zebra ZQ320 por Bluetooth.

## Estado actual

- Proyecto Android base separado del sistema Laravel.
- Soporte `WebView`.
- Interfaz JavaScript `AndroidZebraBridge`.
- Consumo del endpoint Zebra.
- Envío de bytes CPCL por Bluetooth Classic SPP.

## Configuración rápida

1. Abrir esta carpeta en Android Studio.
2. Ajustar `APP_BASE_URL` y `PRINTER_MAC_ADDRESS` en `app/build.gradle.kts`.
3. Emparejar la Zebra ZQ320 desde Android.
4. Instalar la app en un teléfono Android.
5. Desde Laravel, llamar:

```javascript
window.DTMZebraBridge?.printPayment(paymentId);
```

## Notas

- La ZQ320 no usa ESC/POS genérico como impresoras térmicas comunes.
- Este puente usa CPCL y Bluetooth Classic.
- Si más adelante se desea, se puede reemplazar el cliente Bluetooth por Zebra Link-OS SDK sin cambiar el contrato del endpoint Laravel.
