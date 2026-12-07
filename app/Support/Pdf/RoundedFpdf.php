<?php

namespace App\Support\Pdf;

class RoundedFpdf extends \FPDF
{
    public function RoundedRect(float $x, float $y, float $w, float $h, float $radius, string $style = ''): void
    {
        $radius = min(max($radius, 0), $w / 2, $h / 2);
        $corner = $radius * (4 / 3 * (sqrt(2) - 1));
        $op = \in_array($style, ['FD', 'DF'], true) ? 'B' : ($style === 'F' ? 'f' : 'S');
        $k = $this->k;
        $pageHeight = $this->h;

        $this->_out(\sprintf(
            '%.2F %.2F m %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c '
            . '%.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c '
            . '%.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c '
            . '%.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c h %s',
            ($x + $radius) * $k,
            ($pageHeight - $y) * $k,
            ($x + $w - $radius) * $k,
            ($pageHeight - $y) * $k,
            ($x + $w - $radius + $corner) * $k,
            ($pageHeight - $y) * $k,
            ($x + $w) * $k,
            ($pageHeight - $y - $radius + $corner) * $k,
            ($x + $w) * $k,
            ($pageHeight - $y - $radius) * $k,
            ($x + $w) * $k,
            ($pageHeight - $y - $h + $radius) * $k,
            ($x + $w) * $k,
            ($pageHeight - $y - $h + $radius - $corner) * $k,
            ($x + $w - $radius + $corner) * $k,
            ($pageHeight - $y - $h) * $k,
            ($x + $w - $radius) * $k,
            ($pageHeight - $y - $h) * $k,
            ($x + $radius) * $k,
            ($pageHeight - $y - $h) * $k,
            ($x + $radius - $corner) * $k,
            ($pageHeight - $y - $h) * $k,
            $x * $k,
            ($pageHeight - $y - $h + $radius - $corner) * $k,
            $x * $k,
            ($pageHeight - $y - $h + $radius) * $k,
            $x * $k,
            ($pageHeight - $y - $radius) * $k,
            $x * $k,
            ($pageHeight - $y - $radius + $corner) * $k,
            ($x + $radius - $corner) * $k,
            ($pageHeight - $y) * $k,
            ($x + $radius) * $k,
            ($pageHeight - $y) * $k,
            $op
        ));
    }
}
