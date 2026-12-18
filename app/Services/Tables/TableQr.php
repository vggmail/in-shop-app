<?php

namespace App\Services\Tables;

use App\Models\RestaurantTable;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** The QR code of a table. Margin 4 is the white border scanners need. */
class TableQr
{
    /** Sharp at every print size. */
    public function svg(RestaurantTable $table): string
    {
        $svg = $this->write(new ImageRenderer(new RendererStyle(400, 4), new SvgImageBackEnd()), $table);

        return substr($svg, strpos($svg, '<svg')); // without the XML line, so it can stand inside a page
    }

    public function png(RestaurantTable $table): string
    {
        return $this->write(new GDLibRenderer(1000, 4), $table);
    }

    private function write($renderer, RestaurantTable $table): string
    {
        return (new Writer($renderer))->writeString($table->qr_url, 'UTF-8', ErrorCorrectionLevel::M());
    }
}
