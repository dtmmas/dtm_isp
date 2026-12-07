<style>
    @php($receiptInnerGapMm = max(2, (int) ($ticketConfig->ticket_margen_interno_mm ?? 4)))
    @php($receiptInnerGapHalfMm = max(1, $receiptInnerGapMm / 2))
    @php($receiptCutGapMm = $receiptInnerGapMm + 2)
    * {
        box-sizing: border-box;
    }

    .receipt-page {
        width: 100%;
        max-width: {{ (int) $ticketConfig->ticket_rollo_ancho_mm }}mm;
        margin: 0 auto;
        background: #fff;
        overflow: hidden;
        font-family: inherit;
    }

    .receipt-copy {
        padding: {{ $receiptPaddingTop }}mm {{ $receiptPaddingRight }}mm {{ $receiptPaddingBottom }}mm {{ $receiptPaddingLeft }}mm;
    }

    .receipt-copy + .receipt-copy {
        border-top: 2px dashed #000000;
        position: relative;
        margin-top: {{ $receiptCutGapMm }}mm;
        padding-top: {{ $receiptCutGapMm + 1 }}mm;
    }

    .receipt-copy + .receipt-copy::before {
        content: "CORTE AQUI";
        position: absolute;
        top: -12px;
        left: 50%;
        transform: translateX(-50%);
        background: #fff;
        padding: 0 10px;
        font-size: 11px;
        font-weight: 700;
        color: #000000;
        letter-spacing: 0.12em;
    }

    .receipt-company,
    .receipt-centered,
    .receipt-label {
        text-align: center;
    }

    .receipt-company {
        margin-bottom: {{ $receiptInnerGapMm + 1 }}mm;
    }

    .receipt-company h1 {
        margin: 0 0 4px;
        font-size: 16px;
    }

    .receipt-company-logo {
        margin-bottom: {{ $receiptInnerGapMm }}mm;
    }

    .receipt-company-logo img {
        display: inline-block;
        width: {{ (int) $ticketConfig->ticket_logo_ancho }}px;
        height: auto;
        object-fit: contain;
    }

    .receipt-company p {
        margin: {{ $receiptInnerGapHalfMm }}mm 0 0;
        font-size: 12px;
    }

    .receipt-copy,
    .receipt-copy *,
    .receipt-company h1,
    .receipt-company p,
    .receipt-centered,
    .receipt-centered div,
    .receipt-block,
    .receipt-block td,
    .receipt-block span,
    .receipt-kv,
    .receipt-kv td,
    .receipt-kv-label,
    .receipt-kv-value,
    .receipt-label,
    .receipt-cutline {
        font-family: inherit;
        font-size: inherit;
        font-weight: inherit;
        color: inherit;
    }

    .receipt-divider {
        border-top: {{ $dividerWidth }} {{ $dividerStyle }} #000000;
        margin: {{ $receiptInnerGapMm }}mm 0;
    }

    .receipt-block {
        margin-bottom: {{ $receiptInnerGapMm }}mm;
        font-size: 12px;
    }

    .receipt-kv {
        width: 100%;
        border-collapse: collapse;
    }

    .receipt-kv td {
        padding: {{ $receiptInnerGapHalfMm }}mm 0;
        vertical-align: top;
    }

    .receipt-concept-cell,
    .receipt-total-cell {
        padding-top: {{ $receiptInnerGapMm }}mm !important;
    }

    .receipt-kv-label {
        width: 34%;
    }

    .receipt-kv-value {
        text-align: right;
        word-break: break-word;
    }

    .receipt-concept-pill {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: {{ $receiptInnerGapMm + 1 }}mm;
        padding: {{ $receiptInnerGapHalfMm + 1 }}mm {{ $receiptInnerGapMm + 1 }}mm;
        border: 1px solid #000000;
        border-radius: 10px;
        background: #f3f4f6;
    }

    .receipt-concept-pill-label {
        font-size: 12px;
        font-weight: 800;
        color: #000000;
        letter-spacing: 0.02em;
    }

    .receipt-concept-value {
        font-size: 13px;
        font-weight: 700;
        color: #000000;
    }

    .receipt-block strong {
        font-weight: 700;
    }

    .receipt-total-row .receipt-kv-label,
    .receipt-total-row .receipt-kv-value {
        font-weight: 800;
    }

    .receipt-total-pill {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: {{ $receiptInnerGapMm + 1 }}mm;
        padding: {{ $receiptInnerGapHalfMm + 1 }}mm {{ $receiptInnerGapMm + 1 }}mm;
        border: 1px solid #000000;
        border-radius: 10px;
        background: #f3f4f6;
    }

    .receipt-total-pill-label {
        font-size: 12px;
        font-weight: 800;
        color: #000000;
        letter-spacing: 0.02em;
    }

    .receipt-total {
        font-size: 17px;
        font-weight: 900;
        color: #000000;
    }

    .receipt-label {
        margin-top: {{ $receiptInnerGapMm }}mm;
        font-size: 11px;
        font-weight: 700;
        color: #000000;
        letter-spacing: 0.08em;
    }

    .receipt-cutline {
        margin-top: {{ $receiptCutGapMm }}mm;
        padding-top: {{ $receiptInnerGapMm }}mm;
        border-top: 2px dashed #000000;
        text-align: center;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.12em;
        color: #000000;
    }
</style>
