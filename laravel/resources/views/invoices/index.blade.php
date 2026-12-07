<x-app-layout>
    <x-slot name="titulo_pagina">
        {{ __('Listado de Facturas') }}
    </x-slot>
    <x-slot name="opciones_nav">
        <ol class="breadcrumb ms-auto">
        </ol>
    </x-slot>
    @livewire('invoice-component', ['pivot'=>null,'client'=>null])

    <x-slot name="script">
        <script type="text/javascript">
            function printPaymentReceipts(paymentId, options) {
                if (!paymentId) {
                    return Promise.resolve(null);
                }

                const printOptions = Object.assign({
                    allowBrowserFallback: true
                }, options || {});

                if (window.DTMPrinter && typeof window.DTMPrinter.printPaymentReceipt === 'function') {
                    return window.DTMPrinter.printPaymentReceipt(paymentId, printOptions).catch(function () {
                        swal('No fue posible imprimir el recibo. Verifica la app Zebra, QZ Tray o el dialogo del navegador.', {icon: 'warning'});
                        return null;
                    });
                }

                return Promise.resolve(null);
            }

            window.livewire.on('paymentUpdateStore', (message, id, paymentId) => {
                $('#ModalPagar'+id).modal('hide');
                $('#ModalPagarEfectivo'+id).modal('hide');
                swal(message, {icon: "success", buttons: false, timer: 1200});
                printPaymentReceipts(paymentId);
            });
            
        </script>
    </x-slot>
</x-app-layout>
