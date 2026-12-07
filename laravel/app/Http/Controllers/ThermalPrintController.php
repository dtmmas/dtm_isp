<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Traits\FunctionGeneral;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ThermalPrintController extends Controller
{
    use FunctionGeneral;

    public function paymentReceipt(Payment $payment)
    {
        abort_unless($this->canUsePaymentPrinting(), 403);

        $payment->loadMissing('invoice.client_product.client.user', 'invoice.client_product.product', 'user');
        $ticketConfig = ticketPrintConfig();

        return response()->json([
            'printer' => config('printing.thermal.printer'),
            'copies' => max(1, (int) $ticketConfig->ticket_copias),
            'content' => base64_encode($this->buildEscPosReceipt($payment)),
            'fallback_url' => route('payments.print', $payment->id),
        ]);
    }

    public function paymentZebraReceipt(Payment $payment)
    {
        abort_unless($this->canUsePaymentPrinting() && config('printing.mobile_bridge.enabled', true), 403);

        $payment->loadMissing('invoice.client_product.client.user', 'invoice.client_product.product', 'user');
        $ticketConfig = ticketPrintConfig();
        $language = strtolower((string) config('printing.mobile_bridge.default_language', 'zpl'));
        $content = $language === 'cpcl'
            ? $this->buildCpclReceipt($payment)
            : $this->buildZplReceipt($payment);

        return response()->json([
            'driver' => 'zebra',
            'language' => $language,
            'printer_model' => config('printing.mobile_bridge.zebra.model', 'ZQ320'),
            'copies' => max(1, (int) $ticketConfig->ticket_copias),
            'content' => base64_encode($content),
            'fallback_url' => route('payments.print', $payment->id),
        ]);
    }

    public function qzCertificate()
    {
        abort_unless(Auth::check(), 403);

        $path = $this->resolveConfiguredPath(config('printing.thermal.qz.certificate_path'));

        if (!$path || !is_file($path)) {
            return response('', 204)->header('Content-Type', 'text/plain');
        }

        return response(file_get_contents($path), 200)->header('Content-Type', 'text/plain');
    }

    public function qzSign(Request $request)
    {
        abort_unless(Auth::check(), 403);

        $path = $this->resolveConfiguredPath(config('printing.thermal.qz.private_key_path'));
        $payload = (string) $request->query('request', '');

        if ($payload === '' || !$path || !is_file($path)) {
            return response('', 204)->header('Content-Type', 'text/plain');
        }

        $privateKey = openssl_get_privatekey(file_get_contents($path));

        if (!$privateKey) {
            return response('No fue posible cargar la llave privada de QZ Tray.', 500)
                ->header('Content-Type', 'text/plain');
        }

        $signature = null;
        $algorithm = $this->opensslAlgorithm(config('printing.thermal.qz.signature_algorithm', 'SHA512'));

        openssl_sign($payload, $signature, $privateKey, $algorithm);

        if (!$signature) {
            return response('No fue posible firmar la solicitud de QZ Tray.', 500)
                ->header('Content-Type', 'text/plain');
        }

        return response(base64_encode($signature), 200)->header('Content-Type', 'text/plain');
    }

    private function canUsePaymentPrinting()
    {
        $user = Auth::user();

        if (!$user) {
            return false;
        }

        return $user->can('payments.create') || $user->can('payments.index');
    }

    private function buildEscPosReceipt(Payment $payment)
    {
        $company = empresaConfig();
        $ticketConfig = ticketPrintConfig();
        $copies = max(1, (int) $ticketConfig->ticket_copias);
        $lineWidth = $this->lineWidthForRoll($ticketConfig);
        $content = '';

        for ($copy = 1; $copy <= $copies; $copy++) {
            $content .= "\x1B\x40";
            $content .= $this->applySectionStyle('logo', $ticketConfig);
            $content .= "\x1B\x61\x01";
            $content .= $this->normalizeText($company->nombre_empresa)."\n";
            $content .= $this->resetSectionStyle();

            if (!empty($company->slogan_empresa)) {
                $content .= $this->styledWrapText($company->slogan_empresa, $lineWidth, 'encabezado', $ticketConfig, true);
            }

            if (!empty($company->nit_empresa)) {
                $content .= $this->styledWrapText('NIT: '.$company->nit_empresa, $lineWidth, 'encabezado', $ticketConfig, true);
            }

            if (!empty($company->direccion_empresa)) {
                $content .= $this->styledWrapText('DIR: '.$company->direccion_empresa, $lineWidth, 'encabezado', $ticketConfig, true);
            }

            if (!empty($company->telefono_empresa)) {
                $content .= $this->styledWrapText('TEL: '.$company->telefono_empresa, $lineWidth, 'encabezado', $ticketConfig, true);
            }

            $content .= $this->divider($lineWidth);
            $content .= $this->styledCenteredLine($ticketConfig->ticket_documento_titulo.' No. '.$payment->numero, $lineWidth, 'titulo', $ticketConfig);
            $content .= $this->styledCenteredLine((string) $payment->created_at, $lineWidth, 'titulo', $ticketConfig);
            $content .= $this->divider($lineWidth);

            $content .= $this->styledKeyValueLine('Cliente:', $payment->name_client, $lineWidth, 'cliente', $ticketConfig);
            if ($ticketConfig->ticket_mostrar_dpi && !empty(optional($payment->invoice->client_product->client->user)->dni)) {
                $content .= $this->styledKeyValueLine('DPI:', optional($payment->invoice->client_product->client->user)->dni, $lineWidth, 'cliente', $ticketConfig);
            }
            $content .= $this->styledKeyValueLine('Plan:', $payment->name_product, $lineWidth, 'cliente', $ticketConfig);
            if ($ticketConfig->ticket_mostrar_direccion_plan && !empty($payment->address_plan)) {
                $content .= $this->styledKeyValueLine('Direccion:', $payment->address_plan, $lineWidth, 'cliente', $ticketConfig);
            }
            $content .= $this->divider($lineWidth);

            $content .= $this->styledWrapText('Concepto: '.(($payment->invoice->payments_advancement > 0) ? 'Pago adelantado' : 'Pago del mes de '.$this->mesFecha($payment->invoice->date)), $lineWidth, 'concepto', $ticketConfig);
            $content .= $this->styledWrapText('Forma de pago: '.$this->paymentMethodLabel($payment->method_payment), $lineWidth, 'concepto', $ticketConfig);
            $content .= $this->styledWrapText('Monto: '.$payment->price_formatted, $lineWidth, 'concepto', $ticketConfig);

            if (!empty($payment->no_voucher)) {
                $content .= $this->styledWrapText('Transferencia No.: '.$payment->no_voucher, $lineWidth, 'concepto', $ticketConfig);
            }

            if (!empty($payment->reportado_por)) {
                $content .= $this->styledWrapText('Reportado por: '.$payment->reportado_por, $lineWidth, 'concepto', $ticketConfig);
            }

            if ($ticketConfig->ticket_mostrar_observacion && !empty($payment->observation)) {
                $content .= $this->styledWrapText('Obs: '.$payment->observation, $lineWidth, 'concepto', $ticketConfig);
            }

            if (!empty($ticketConfig->ticket_mensaje_final)) {
                $content .= $this->divider($lineWidth);
                $content .= $this->styledWrapText($ticketConfig->ticket_mensaje_final, $lineWidth, 'pie', $ticketConfig, true);
            }

            $content .= $this->divider($lineWidth);
            $content .= $this->styledCenteredLine($this->copyLabel($copy, $copies), $lineWidth, 'pie', $ticketConfig);
            $content .= "\n\n\n";
            $content .= "\x1D\x56\x00";
        }

        return $content;
    }

    private function buildCpclReceipt(Payment $payment)
    {
        $company = empresaConfig();
        $ticketConfig = ticketPrintConfig();
        $lineWidth = $this->cpclMaxCharsForRoll($ticketConfig);
        $pageWidth = $this->cpclPageWidthForRoll($ticketConfig);
        $leftMargin = $this->cpclMarginDots((int) $ticketConfig->ticket_margen_izquierdo_mm);
        $rightMargin = $this->cpclMarginDots((int) $ticketConfig->ticket_margen_derecho_mm);
        $contentWidth = max(220, $pageWidth - $leftMargin - $rightMargin);
        $contentRight = $leftMargin + $contentWidth;
        $dividerThickness = $this->cpclDividerThickness($ticketConfig->ticket_separador_grosor ?? 'normal');
        $eol = "\r\n";
        $lines = [];

        $this->appendCpclWrapped($lines, $company->nombre_empresa ?? '', true, 'logo', $lineWidth);

        if (!empty($company->slogan_empresa)) {
            $this->appendCpclWrapped($lines, $company->slogan_empresa, true, 'encabezado', $lineWidth);
        }

        if (!empty($company->nit_empresa)) {
            $this->appendCpclWrapped($lines, 'NIT: '.$company->nit_empresa, true, 'encabezado', $lineWidth);
        }

        if (!empty($company->direccion_empresa)) {
            $this->appendCpclWrapped($lines, 'DIR: '.$company->direccion_empresa, true, 'encabezado', $lineWidth);
        }

        if (!empty($company->telefono_empresa)) {
            $this->appendCpclWrapped($lines, 'TEL: '.$company->telefono_empresa, true, 'encabezado', $lineWidth);
        }

        $lines[] = ['type' => 'divider'];
        $this->appendCpclWrapped($lines, ($ticketConfig->ticket_documento_titulo ?: 'RECIBO').' No. '.$payment->numero, true, 'titulo', $lineWidth);
        $this->appendCpclWrapped($lines, (string) $payment->created_at, true, 'titulo', $lineWidth);
        $lines[] = ['type' => 'divider'];

        $this->appendCpclKeyValue($lines, 'Cliente', $payment->name_client, 'cliente', $lineWidth);

        if ($ticketConfig->ticket_mostrar_dpi && !empty(optional($payment->invoice->client_product->client->user)->dni)) {
            $this->appendCpclKeyValue($lines, 'DPI', optional($payment->invoice->client_product->client->user)->dni, 'cliente', $lineWidth);
        }

        $this->appendCpclKeyValue($lines, 'Plan', $payment->name_product, 'cliente', $lineWidth);

        if ($ticketConfig->ticket_mostrar_direccion_plan && !empty($payment->address_plan)) {
            $this->appendCpclKeyValue($lines, 'Direccion', $payment->address_plan, 'cliente', $lineWidth);
        }

        $lines[] = ['type' => 'divider'];
        $this->appendCpclWrapped($lines, 'Concepto: '.(($payment->invoice->payments_advancement > 0) ? 'Pago adelantado' : 'Pago del mes de '.$this->mesFecha($payment->invoice->date)), false, 'concepto', $lineWidth);
        $this->appendCpclKeyValue($lines, 'Forma de pago', $this->paymentMethodLabel($payment->method_payment), 'concepto', $lineWidth);
        $lines[] = ['type' => 'divider'];
        $this->appendCpclWrapped($lines, 'Monto: '.$payment->price_formatted, false, 'concepto', $lineWidth);
        $lines[] = ['type' => 'divider'];

        if (!empty($payment->no_voucher)) {
            $this->appendCpclKeyValue($lines, 'Transferencia No', $payment->no_voucher, 'concepto', $lineWidth);
        }

        if (!empty($payment->reportado_por)) {
            $this->appendCpclKeyValue($lines, 'Reportado por', $payment->reportado_por, 'concepto', $lineWidth);
        }

        if ($ticketConfig->ticket_mostrar_observacion && !empty($payment->observation)) {
            $lines[] = ['type' => 'divider'];
            $this->appendCpclWrapped($lines, 'Observacion: '.$payment->observation, false, 'concepto', $lineWidth);
        }

        if (!empty($ticketConfig->ticket_mensaje_final)) {
            $lines[] = ['type' => 'divider'];
            $this->appendCpclWrapped($lines, $ticketConfig->ticket_mensaje_final, true, 'pie', $lineWidth);
        }

        $lines[] = ['type' => 'divider'];
        $this->appendCpclWrapped($lines, $this->copyLabel(1, max(1, (int) $ticketConfig->ticket_copias)), true, 'pie', $lineWidth);

        $height = max(520, 40 + (count($lines) * 28) + 60);
        $content = '! 0 200 200 '.$height.' 1'.$eol;
        $content .= 'PW '.$pageWidth.$eol;

        $y = 20;

        foreach ($lines as $line) {
            if ($line['type'] === 'divider') {
                $content .= 'LINE '.$leftMargin.' '.$y.' '.$contentRight.' '.$y.' '.$dividerThickness.$eol;
                $y += 16;
                continue;
            }

            $style = $this->cpclStyle($ticketConfig, $line['style']);
            $x = $line['center']
                ? $this->cpclCenteredX($line['text'], $leftMargin, $contentWidth, $style['char_width'])
                : $leftMargin;

            $content .= 'TEXT '.$style['font'].' '.$style['size'].' '.$x.' '.$y.' '.$line['text'].$eol;
            $y += $style['line_height'];
        }

        $content .= 'FORM'.$eol.'PRINT'.$eol;

        return $content;
    }

    private function buildZplReceipt(Payment $payment)
    {
        $company = empresaConfig();
        $ticketConfig = ticketPrintConfig();
        $pageWidth = $this->zplPageWidthForRoll($ticketConfig);
        $leftMargin = $this->zplMarginDots((int) $ticketConfig->ticket_margen_izquierdo_mm);
        $rightMargin = $this->zplMarginDots((int) $ticketConfig->ticket_margen_derecho_mm);
        $contentWidth = max(320, $pageWidth - $leftMargin - $rightMargin);
        $currentY = 20 + $this->zplMarginDots((int) $ticketConfig->ticket_margen_superior_mm);
        $logo = $this->zplGraphicFromLogo($ticketConfig, $contentWidth);
        $eol = "\r\n";
        $zpl = '';

        if ($logo) {
            $zpl .= '^XA'.$eol;
            $zpl .= '^IDR:LOGO.GRF^FS'.$eol;
            $zpl .= '^XZ'.$eol;
            $zpl .= '~DGR:LOGO.GRF,'.$logo['total_bytes'].','.$logo['bytes_per_row'].','.$logo['hex'].$eol;
        }

        $zpl .= '^XA'.$eol;
        $zpl .= '^PW'.$pageWidth.$eol;
        $zpl .= '^LH0,0'.$eol;
        $zpl .= '^CI28'.$eol;

        if ($logo) {
            $zpl .= '^FO'.$this->zplCenteredX($pageWidth, $logo['width']).','.$currentY
                .'^XGR:LOGO.GRF,1,1^FS'.$eol;
            $currentY += $logo['height'] + 12;
        }

        $currentY = $this->appendZplCenteredText($zpl, $company->nombre_empresa ?? '', $currentY, $pageWidth, 38, 38, true);
        $currentY = $this->appendZplCenteredText($zpl, $company->slogan_empresa ?? '', $currentY, $pageWidth, 22, 22);
        $currentY = $this->appendZplCenteredText($zpl, empty($company->nit_empresa) ? '' : 'NIT: '.$company->nit_empresa, $currentY, $pageWidth, 22, 22);
        $currentY = $this->appendZplCenteredText($zpl, empty($company->direccion_empresa) ? '' : 'Dir: '.$company->direccion_empresa, $currentY, $pageWidth, 20, 20);
        $currentY = $this->appendZplCenteredText($zpl, empty($company->telefono_empresa) ? '' : 'Tel: '.$company->telefono_empresa, $currentY, $pageWidth, 20, 20);

        $currentY = $this->appendZplDivider($zpl, $currentY, $leftMargin, $contentWidth, $ticketConfig->ticket_separador_grosor ?? 'normal');
        $currentY = $this->appendZplCenteredText($zpl, ($ticketConfig->ticket_documento_titulo ?: 'RECIBO').' No. '.$payment->numero, $currentY, $pageWidth, 30, 30, true);
        $currentY = $this->appendZplCenteredText($zpl, (string) $payment->created_at, $currentY, $pageWidth, 22, 22);
        $currentY = $this->appendZplDivider($zpl, $currentY, $leftMargin, $contentWidth, $ticketConfig->ticket_separador_grosor ?? 'normal');

        $currentY = $this->appendZplKeyValueBlock($zpl, 'Cliente', $payment->name_client, $currentY, $leftMargin, $contentWidth, 20, 24);

        if ($ticketConfig->ticket_mostrar_dpi && !empty(optional($payment->invoice->client_product->client->user)->dni)) {
            $currentY = $this->appendZplKeyValueBlock($zpl, 'DPI', optional($payment->invoice->client_product->client->user)->dni, $currentY, $leftMargin, $contentWidth, 20, 24);
        }

        $currentY = $this->appendZplKeyValueBlock($zpl, 'Plan', $payment->name_product, $currentY, $leftMargin, $contentWidth, 20, 24);

        if ($ticketConfig->ticket_mostrar_direccion_plan && !empty($payment->address_plan)) {
            $currentY = $this->appendZplKeyValueBlock($zpl, 'Direccion', $payment->address_plan, $currentY, $leftMargin, $contentWidth, 20, 24);
        }

        $currentY = $this->appendZplDivider($zpl, $currentY, $leftMargin, $contentWidth, $ticketConfig->ticket_separador_grosor ?? 'normal');
        $currentY = $this->appendZplBoxedText($zpl, 'Concepto:', (($payment->invoice->payments_advancement > 0) ? 'Pago adelantado' : 'Pago del mes de '.$this->mesFecha($payment->invoice->date)), $currentY, $leftMargin, $contentWidth, 22, 24);
        $currentY = $this->appendZplKeyValueBlock($zpl, 'Forma de pago', $this->paymentMethodLabel($payment->method_payment), $currentY, $leftMargin, $contentWidth, 20, 24);
        $currentY = $this->appendZplBoxedText($zpl, 'Monto:', $payment->price_formatted, $currentY, $leftMargin, $contentWidth, 22, 34, true);

        if (!empty($payment->no_voucher)) {
            $currentY = $this->appendZplKeyValueBlock($zpl, 'Transferencia No', $payment->no_voucher, $currentY, $leftMargin, $contentWidth, 20, 24);
        }

        if (!empty($payment->reportado_por)) {
            $currentY = $this->appendZplKeyValueBlock($zpl, 'Reportado por', $payment->reportado_por, $currentY, $leftMargin, $contentWidth, 20, 24);
        }

        if ($ticketConfig->ticket_mostrar_observacion && !empty($payment->observation)) {
            $currentY = $this->appendZplDivider($zpl, $currentY, $leftMargin, $contentWidth, $ticketConfig->ticket_separador_grosor ?? 'normal');
            $currentY = $this->appendZplParagraph($zpl, 'Observacion: '.$payment->observation, $currentY, $leftMargin, $contentWidth, 20, 20);
        }

        if (!empty($ticketConfig->ticket_mensaje_final)) {
            $currentY = $this->appendZplDivider($zpl, $currentY, $leftMargin, $contentWidth, $ticketConfig->ticket_separador_grosor ?? 'normal');
            $currentY = $this->appendZplCenteredText($zpl, $ticketConfig->ticket_mensaje_final, $currentY, $pageWidth, 22, 22, true);
        }

        $currentY = $this->appendZplDivider($zpl, $currentY, $leftMargin, $contentWidth, $ticketConfig->ticket_separador_grosor ?? 'normal');
        $currentY = $this->appendZplCenteredText($zpl, $this->copyLabel(1, max(1, (int) $ticketConfig->ticket_copias)), $currentY, $pageWidth, 20, 20, true);
        $currentY += $this->zplMarginDots((int) $ticketConfig->ticket_margen_inferior_mm) + 20;

        $zpl .= '^LL'.$currentY.$eol;
        $zpl .= '^PQ1,0,1,Y'.$eol;
        $zpl .= '^XZ';

        return $zpl;
    }

    private function centeredLine($text, $lineWidth)
    {
        $text = $this->normalizeText($text);

        if (mb_strlen($text) >= $lineWidth) {
            return $text."\n";
        }

        $padding = (int) floor(($lineWidth - mb_strlen($text)) / 2);

        return str_repeat(' ', max(0, $padding)).$text."\n";
    }

    private function divider($lineWidth)
    {
        return str_repeat('-', $lineWidth)."\n";
    }

    private function appendCpclWrapped(&$lines, $text, $center, $style, $lineWidth)
    {
        $wrapped = trim($this->wrapText($text, $lineWidth, false));

        if ($wrapped === '') {
            return;
        }

        foreach (explode("\n", $wrapped) as $line) {
            $lines[] = [
                'type' => 'text',
                'text' => $this->cpclSafeText($line),
                'center' => $center,
                'style' => $style,
            ];
        }
    }

    private function appendCpclKeyValue(&$lines, $label, $value, $style, $lineWidth)
    {
        $wrapped = trim($this->keyValueLine((string) $label, (string) $value, $lineWidth));

        if ($wrapped === '') {
            return;
        }

        foreach (explode("\n", $wrapped) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $lines[] = [
                'type' => 'text',
                'text' => $this->cpclSafeText($line),
                'center' => false,
                'style' => $style,
            ];
        }
    }

    private function wrapText($text, $lineWidth, $center = false)
    {
        $text = $this->normalizeText($text);

        if ($text === '') {
            return '';
        }

        $wrapped = wordwrap($text, $lineWidth, "\n", true);
        $lines = explode("\n", $wrapped);
        $formatted = '';

        foreach ($lines as $line) {
            $formatted .= $center ? $this->centeredLine($line, $lineWidth) : $line."\n";
        }

        return $formatted;
    }

    private function keyValueLine($label, $value, $lineWidth)
    {
        $label = $this->normalizeText($label);
        $value = $this->normalizeText($value);

        if ($label === '') {
            return $this->wrapText($value, $lineWidth);
        }

        $labelText = $label.':';
        $minGap = 2;
        $availableValueWidth = $lineWidth - mb_strlen($labelText) - $minGap;

        if ($availableValueWidth < 8) {
            return $this->wrapText($labelText.' '.$value, $lineWidth);
        }

        if (mb_strlen($value) <= $availableValueWidth) {
            return $labelText.str_repeat(' ', $lineWidth - mb_strlen($labelText) - mb_strlen($value)).$value."\n";
        }

        $wrappedValue = explode("\n", wordwrap($value, $availableValueWidth, "\n", true));
        $output = $labelText.str_repeat(' ', max($minGap, $lineWidth - mb_strlen($labelText) - mb_strlen($wrappedValue[0]))).$wrappedValue[0]."\n";
        $indent = str_repeat(' ', mb_strlen($labelText) + $minGap);

        foreach (array_slice($wrappedValue, 1) as $line) {
            $output .= $indent.$line."\n";
        }

        return $output;
    }

    private function styledCenteredLine($text, $lineWidth, $section, $ticketConfig)
    {
        return "\x1B\x61\x01"
            .$this->applySectionStyle($section, $ticketConfig)
            .$this->centeredLine($text, $lineWidth)
            .$this->resetSectionStyle()
            ."\x1B\x61\x00";
    }

    private function styledWrapText($text, $lineWidth, $section, $ticketConfig, $center = false)
    {
        return "\x1B\x61".($center ? "\x01" : "\x00")
            .$this->applySectionStyle($section, $ticketConfig)
            .$this->wrapText($text, $lineWidth, $center)
            .$this->resetSectionStyle()
            ."\x1B\x61\x00";
    }

    private function styledKeyValueLine($label, $value, $lineWidth, $section, $ticketConfig)
    {
        return "\x1B\x61\x00"
            .$this->applySectionStyle($section, $ticketConfig)
            .$this->keyValueLine($label, $value, $lineWidth)
            .$this->resetSectionStyle();
    }

    private function applySectionStyle($section, $ticketConfig)
    {
        $style = ticketSectionStyle($ticketConfig, $section);
        $commands = '';

        $commands .= "\x1B\x4D".($style->familia === 'mono' ? "\x01" : "\x00");
        $commands .= "\x1B\x45".($style->peso === 'normal' ? "\x00" : "\x01");
        $commands .= "\x1B\x47".($style->peso === 'full' ? "\x01" : "\x00");
        $commands .= "\x1D\x21".$this->escPosSizeCommand($style->tamano);

        return $commands;
    }

    private function resetSectionStyle()
    {
        return "\x1B\x45\x00\x1B\x47\x00\x1D\x21\x00\x1B\x4D\x00";
    }

    private function escPosSizeCommand($fontSize)
    {
        if ($fontSize >= 20) {
            return "\x11";
        }

        if ($fontSize >= 16) {
            return "\x10";
        }

        return "\x00";
    }

    private function lineWidthForRoll($ticketConfig)
    {
        switch ((int) $ticketConfig->ticket_rollo_ancho_mm) {
            case 112:
                return 60;
            case 110:
                return 58;
            case 80:
                return 42;
            case 72:
                return 38;
            case 58:
            default:
                return max(24, (int) config('printing.thermal.line_width', 32));
        }
    }

    private function cpclPageWidthForRoll($ticketConfig)
    {
        switch ((int) $ticketConfig->ticket_rollo_ancho_mm) {
            case 112:
                return 832;
            case 110:
                return 800;
            case 80:
                return 576;
            case 72:
                return 512;
            case 58:
            default:
                return 384;
        }
    }

    private function cpclMaxCharsForRoll($ticketConfig)
    {
        switch ((int) $ticketConfig->ticket_rollo_ancho_mm) {
            case 112:
                return 54;
            case 110:
                return 52;
            case 80:
                return 36;
            case 72:
                return 32;
            case 58:
            default:
                return 28;
        }
    }

    private function cpclStyle($ticketConfig, $section)
    {
        $style = ticketSectionStyle($ticketConfig, $section);
        $isEmphasis = in_array($section, ['logo', 'titulo', 'concepto'], true);
        $font = $isEmphasis ? 4 : 7;
        $charWidth = $font === 4 ? 14 : 12;
        $lineHeight = $font === 4 ? 34 : 30;

        if ($style->tamano >= 16) {
            $font = 4;
            $charWidth = 14;
            $lineHeight = 36;
        }

        if ($style->peso === 'full') {
            $lineHeight += 2;
        } elseif ($style->peso === 'normal') {
            $lineHeight -= 1;
        }

        if ($section === 'pie') {
            $lineHeight = max(28, $lineHeight - 1);
        }

        return ['font' => $font, 'size' => 0, 'line_height' => $lineHeight, 'char_width' => $charWidth];
    }

    private function cpclCenteredX($text, $leftMargin, $contentWidth, $charWidth)
    {
        $textWidth = mb_strlen($text) * $charWidth;

        return max($leftMargin, (int) floor($leftMargin + (($contentWidth - $textWidth) / 2)));
    }

    private function cpclSafeText($text)
    {
        return rtrim(str_replace(["\n", "\r"], '', Str::ascii((string) $text)));
    }

    private function cpclMarginDots($mm)
    {
        return max(12, (int) round($mm * 8));
    }

    private function cpclDividerThickness($weight)
    {
        switch ((string) $weight) {
            case 'full':
                return 4;
            case 'high':
                return 3;
            case 'medium':
                return 2;
            case 'normal':
            default:
                return 1;
        }
    }

    private function zplPageWidthForRoll($ticketConfig)
    {
        switch ((int) $ticketConfig->ticket_rollo_ancho_mm) {
            case 112:
                return 832;
            case 110:
                return 800;
            case 80:
                return 576;
            case 72:
                return 512;
            case 58:
            default:
                return 420;
        }
    }

    private function zplMarginDots($mm)
    {
        return max(8, (int) round($mm * 8));
    }

    private function zplCenteredX($pageWidth, $elementWidth)
    {
        return max(0, (int) floor(($pageWidth - $elementWidth) / 2));
    }

    private function appendZplCenteredText(&$zpl, $text, $y, $pageWidth, $fontHeight, $fontWidth, $bold = false)
    {
        $text = trim($this->normalizeText($text));

        if ($text === '') {
            return $y;
        }

        $zpl .= '^FO0,'.$y.'^FB'.$pageWidth.',3,4,C,0^A0N,'.$fontHeight.','.$fontWidth
            .'^FD'.$this->zplEscape($text).'^FS';

        return $y + ($fontHeight + ($bold ? 12 : 10));
    }

    private function appendZplDivider(&$zpl, $y, $x, $width, $weight)
    {
        $thickness = $this->cpclDividerThickness($weight) + 1;
        $zpl .= '^FO'.$x.','.$y.'^GB'.$width.','.$thickness.','.$thickness.'^FS';

        return $y + 18;
    }

    private function appendZplKeyValue(&$zpl, $label, $value, $y, $x, $width, $fontHeight, $fontWidth)
    {
        $wrapped = trim($this->keyValueLine((string) $label, (string) $value, max(20, (int) floor($width / max(10, $fontWidth)))));

        if ($wrapped === '') {
            return $y;
        }

        foreach (explode("\n", $wrapped) as $line) {
            $line = rtrim($line);

            if ($line === '') {
                continue;
            }

            $zpl .= '^FO'.$x.','.$y.'^A0N,'.$fontHeight.','.$fontWidth.'^FD'.$this->zplEscape($line).'^FS';
            $y += $fontHeight + 8;
        }

        return $y + 2;
    }

    private function appendZplKeyValueBlock(&$zpl, $label, $value, $y, $x, $width, $labelFont, $valueFont)
    {
        $label = trim($this->normalizeText($label));
        $value = trim($this->normalizeText($value));

        if ($value === '') {
            return $y;
        }

        if ($label !== '') {
            $zpl .= '^FO'.$x.','.$y.'^A0N,'.$labelFont.','.$labelFont.'^FD'.$this->zplEscape($label.':').'^FS';
            $y += $labelFont + 4;
        }

        $lines = preg_split('/\r\n|\r|\n/', trim(wordwrap($value, max(18, (int) floor($width / max(10, $valueFont))), "\n", true)));

        foreach ($lines as $line) {
            $line = trim((string) $line);

            if ($line === '') {
                continue;
            }

            $zpl .= '^FO'.($x + 8).','.$y.'^A0N,'.$valueFont.','.$valueFont.'^FD'.$this->zplEscape($line).'^FS';
            $y += $valueFont + 6;
        }

        return $y + 8;
    }

    private function appendZplParagraph(&$zpl, $text, $y, $x, $width, $fontHeight, $fontWidth)
    {
        $text = trim($this->normalizeText($text));

        if ($text === '') {
            return $y;
        }

        $zpl .= '^FO'.$x.','.$y.'^FB'.$width.',4,4,L,0^A0N,'.$fontHeight.','.$fontWidth.'^FD'.$this->zplEscape($text).'^FS';

        return $y + ($fontHeight * 3);
    }

    private function appendZplBoxedText(&$zpl, $label, $value, $y, $x, $width, $labelFont, $valueFont, $emphasis = false)
    {
        $boxHeight = max($emphasis ? 84 : 72, 24 + $labelFont + ($valueFont * 2));
        $zpl .= '^FO'.$x.','.$y.'^GB'.$width.','.$boxHeight.',2^FS';
        $zpl .= '^FO'.($x + 14).','.($y + 10).'^A0N,'.$labelFont.','.$labelFont.'^FD'.$this->zplEscape($label).'^FS';
        $zpl .= '^FO'.($x + 14).','.($y + 32).'^FB'.($width - 28).',2,4,L,0^A0N,'.$valueFont.','.$valueFont
            .'^FD'.$this->zplEscape($this->normalizeText($value)).'^FS';

        return $y + $boxHeight + 12;
    }

    private function zplEscape($text)
    {
        return str_replace(['\\', '^', '~'], ['\\\\', '\^', '\~'], (string) $text);
    }

    private function zplGraphicFromLogo($ticketConfig, $maxWidth)
    {
        if (!extension_loaded('gd') || !($ticketConfig->ticket_mostrar_logo ?? false)) {
            return null;
        }

        $path = base_path('../'.ltrim(logoEmpresaConfig(), '/'));

        if (!is_file($path)) {
            return null;
        }

        $imageInfo = @getimagesize($path);

        if (!$imageInfo || empty($imageInfo['mime'])) {
            return null;
        }

        switch ($imageInfo['mime']) {
            case 'image/png':
                $source = @imagecreatefrompng($path);
                break;
            case 'image/jpeg':
                $source = @imagecreatefromjpeg($path);
                break;
            case 'image/gif':
                $source = @imagecreatefromgif($path);
                break;
            case 'image/webp':
                $source = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false;
                break;
            default:
                $source = false;
                break;
        }

        if (!$source) {
            return null;
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        if ($sourceWidth <= 0 || $sourceHeight <= 0) {
            imagedestroy($source);
            return null;
        }

        imagealphablending($source, true);
        imagesavealpha($source, true);

        $targetWidth = min(max(64, (int) round((int) $ticketConfig->ticket_logo_ancho * 1.2)), min($maxWidth, 144));
        $targetHeight = min(64, max(20, (int) round(($sourceHeight / $sourceWidth) * $targetWidth)));
        $bytesPerRow = (int) ceil($targetWidth / 8);
        $canvasWidth = $bytesPerRow * 8;
        $target = imagecreatetruecolor($canvasWidth, $targetHeight);

        $white = imagecolorallocate($target, 255, 255, 255);
        imagefill($target, 0, 0, $white);
        imagealphablending($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);

        $hex = '';

        for ($y = 0; $y < $targetHeight; $y++) {
            for ($byte = 0; $byte < $bytesPerRow; $byte++) {
                $value = 0;

                for ($bit = 0; $bit < 8; $bit++) {
                    $pixelX = ($byte * 8) + $bit;
                    $rgb = imagecolorat($target, min($pixelX, $targetWidth - 1), $y);
                    $r = ($rgb >> 16) & 0xFF;
                    $g = ($rgb >> 8) & 0xFF;
                    $b = $rgb & 0xFF;
                    $gray = (int) round(($r * 0.299) + ($g * 0.587) + ($b * 0.114));
                    $isBlack = $pixelX < $targetWidth && $gray < 215;
                    $value = ($value << 1) | ($isBlack ? 1 : 0);
                }

                $hex .= strtoupper(str_pad(dechex($value), 2, '0', STR_PAD_LEFT));
            }
        }

        imagedestroy($target);
        imagedestroy($source);

        return [
            'width' => $canvasWidth,
            'height' => $targetHeight,
            'bytes_per_row' => $bytesPerRow,
            'total_bytes' => $bytesPerRow * $targetHeight,
            'hex' => $hex,
        ];
    }

    private function normalizeText($value)
    {
        $value = Str::ascii((string) $value);
        $value = preg_replace('/\s+/', ' ', $value);

        return trim((string) $value);
    }

    private function paymentMethodLabel($method)
    {
        switch ((string) $method) {
            case '1':
                return 'Deposito';
            case '2':
                return 'Tarjeta';
            case '3':
                return 'Efectivo';
            default:
                return 'Indefinido';
        }
    }

    private function copyLabel($copy, $copies)
    {
        if ($copies <= 1) {
            return 'ORIGINAL';
        }

        return $copy === 1 ? 'COPIA CLIENTE' : 'COPIA EMPRESA';
    }

    private function opensslAlgorithm($algorithm)
    {
        switch (strtoupper((string) $algorithm)) {
            case 'SHA1':
                return OPENSSL_ALGO_SHA1;
            case 'SHA256':
                return OPENSSL_ALGO_SHA256;
            case 'SHA512':
            default:
                return OPENSSL_ALGO_SHA512;
        }
    }

    private function resolveConfiguredPath($path)
    {
        if (empty($path)) {
            return null;
        }

        if (preg_match('/^[A-Za-z]:\\\\/', $path) || Str::startsWith($path, ['/', '\\'])) {
            return $path;
        }

        return base_path($path);
    }
}
