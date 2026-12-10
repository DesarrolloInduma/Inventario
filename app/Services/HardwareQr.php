<?php

namespace App\Services;

use App\Models\Hardware;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class HardwareQr
{
    public function fichaUrl(Hardware $hardware): string
    {
        return route('hardware.ficha', $hardware->Hw_Serial, absolute: true);
    }

    /** Returns a data:image/svg+xml;base64,... URI suitable for <img src>. */
    public function svgDataUri(string $url): string
    {
        $options = new QROptions;
        $options->outputInterface = QRMarkupSVG::class;
        $options->scale = 5;
        $options->addQuietzone = true;

        $rendered = (new QRCode($options))->render($url);

        // v6 may already return a data URI.
        if (str_starts_with($rendered, 'data:')) {
            return $rendered;
        }

        return 'data:image/svg+xml;base64,'.base64_encode($rendered);
    }
}