<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ strtolower($ticketConfig->ticket_documento_titulo) }} {{ $payment->numero }}</title>
    @php($data = empresaConfig())
    @php($encabezadoStyle = ticketSectionStyleCss($ticketConfig, 'encabezado'))
    @php($logoStyle = ticketSectionStyleCss($ticketConfig, 'logo'))
    @php($tituloStyle = ticketSectionStyleCss($ticketConfig, 'titulo'))
    @php($clienteStyle = ticketSectionStyleCss($ticketConfig, 'cliente'))
    @php($conceptoStyle = ticketSectionStyleCss($ticketConfig, 'concepto'))
    @php($pieStyle = ticketSectionStyleCss($ticketConfig, 'pie'))
    @php($receiptPaddingTop = (int) $ticketConfig->ticket_margen_superior_mm)
    @php($receiptPaddingRight = (int) $ticketConfig->ticket_margen_derecho_mm)
    @php($receiptPaddingBottom = (int) $ticketConfig->ticket_margen_inferior_mm)
    @php($receiptPaddingLeft = (int) $ticketConfig->ticket_margen_izquierdo_mm)
    @php($dividerStyle = $ticketConfig->ticket_separador_estilo)
    @php($dividerWidth = ticketDividerWidthCss($ticketConfig->ticket_separador_grosor ?? 'normal'))
    @php($ticketLogoSrc = dirname(base_path()).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, logoEmpresaConfig()))
    <style>
        @page {
            margin: 0;
        }

        body {
            margin: 0;
            padding: 0;
            color: #0f172a;
            background: #ffffff;
        }

        body.receipt-pdf {
            font-family: Helvetica, Arial, sans-serif;
        }

        .receipt-page-pdf,
        .receipt-page-pdf .receipt-company,
        .receipt-page-pdf .receipt-company h1,
        .receipt-page-pdf .receipt-company p,
        .receipt-page-pdf .receipt-centered,
        .receipt-page-pdf .receipt-centered div,
        .receipt-page-pdf .receipt-block,
        .receipt-page-pdf .receipt-block td,
        .receipt-page-pdf .receipt-block span,
        .receipt-page-pdf .receipt-kv,
        .receipt-page-pdf .receipt-kv td,
        .receipt-page-pdf .receipt-kv-label,
        .receipt-page-pdf .receipt-kv-value,
        .receipt-page-pdf .receipt-label,
        .receipt-page-pdf .receipt-cutline,
        .receipt-page-pdf .receipt-concept-pill-label,
        .receipt-page-pdf .receipt-concept-value,
        .receipt-page-pdf .receipt-total-pill-label,
        .receipt-page-pdf .receipt-total {
            font-family: Helvetica, Arial, sans-serif !important;
        }

        .receipt-page.receipt-page-pdf {
            max-width: none;
            width: {{ (int) $ticketConfig->ticket_rollo_ancho_mm }}mm;
        }

        .receipt-page-pdf .receipt-copy {
            page-break-inside: avoid;
        }

        .receipt-page-pdf .receipt-copy + .receipt-copy {
            margin-top: 10px;
            padding-top: 16px;
        }

        .receipt-page-pdf .receipt-company {
            margin-bottom: 8px;
        }

        .receipt-page-pdf .receipt-company-logo img {
            max-width: {{ (int) $ticketConfig->ticket_logo_ancho }}px;
        }

        .receipt-page-pdf .receipt-divider {
            margin: 8px 0;
        }

        .receipt-page-pdf .receipt-kv {
            table-layout: fixed;
        }

        .receipt-page-pdf .receipt-kv-label {
            width: 38%;
            text-align: left;
            padding-right: 6px;
        }

        .receipt-page-pdf .receipt-kv-value {
            width: 62%;
            text-align: right;
            word-wrap: break-word;
        }

        .receipt-page-pdf .receipt-concept-pill,
        .receipt-page-pdf .receipt-total-pill {
            display: table;
            width: 100%;
            border-collapse: collapse;
            padding: 0;
            background: #f3f4f6;
        }

        .receipt-page-pdf .receipt-concept-pill-label,
        .receipt-page-pdf .receipt-concept-value,
        .receipt-page-pdf .receipt-total-pill-label,
        .receipt-page-pdf .receipt-total {
            display: table-cell;
            vertical-align: middle;
            padding: 7px 10px;
        }

        .receipt-page-pdf .receipt-concept-pill-label,
        .receipt-page-pdf .receipt-total-pill-label {
            text-align: left;
        }

        .receipt-page-pdf .receipt-concept-value,
        .receipt-page-pdf .receipt-total {
            text-align: right;
        }

        .receipt-page-pdf .receipt-total {
            white-space: nowrap;
        }
    </style>
    @include('payments.partials.receipt-styles')
</head>
<body class="receipt-pdf">
    <div class="receipt-page receipt-page-pdf">
        @for ($copy = 1; $copy <= $ticketConfig->ticket_copias; $copy++)
            @include('payments.partials.receipt-copy', ['ticketLogoSrc' => $ticketLogoSrc, 'copy' => $copy])
        @endfor
    </div>
</body>
</html>
