<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Services\Onchain;

use App\Support\TronAddress;

class WalletGraphChart
{
    /** @var array<string, string> */
    public const COLORS = [
        'subject' => '#111827',
        'eoa' => '#6366f1',
        'contract' => '#0f766e',
        'token' => '#4f46e5',
        'spam' => '#be123c',
        'dust' => '#d97706',
        'unknown' => '#94a3b8',
        'in' => '#c7d2fe',
        'out' => '#99f6e4',
        'internal' => '#e2e8f0',
    ];

    /** @var array<string, string> */
    private const WEB_COLORS = [
        'subject' => '#c5ff41',
        'eoa' => '#6db4e0',
        'contract' => '#52b8aa',
        'token' => '#967dff',
        'spam' => '#f2635f',
        'dust' => '#e8b640',
        'unknown' => '#a1a3a5',
        'in' => '#52b8aa',
        'out' => '#967dff',
        'internal' => '#a1a3a5',
    ];

    /**
     * Raster-safe graph for DomPDF: php-svg-lib chokes on inline HTML SVG
     * (default black fill on lines, viewBox bugs, inherited DejaVu font).
     *
     * @param  array<string, mixed>  $graph
     */
    public function pdfMarkup(array $graph): string
    {
        $svg = $this->svg($graph, 520, 400, true);
        if ($svg === '') {
            return '';
        }

        $dir = storage_path('app/pdf-graphs');
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return '';
        }

        $path = $dir.DIRECTORY_SEPARATOR.hash('sha1', $svg).'.svg';
        if (! is_file($path)) {
            file_put_contents($path, $svg);
        }

        $src = 'file:///'.str_replace('\\', '/', $path);

        return '<img src="'.$src.'" width="520" height="400" alt="">';
    }

    /**
     * @param  array<string, mixed>  $graph
     */
    public function svg(array $graph, ?int $width = null, ?int $height = null, bool $forPdf = false): string
    {
        $width = $width ?? ($forPdf ? 520 : 880);
        $height = $height ?? ($forPdf ? 400 : 640);
        $nodes = is_array($graph['nodes'] ?? null) ? $graph['nodes'] : [];
        $edges = is_array($graph['edges'] ?? null) ? $graph['edges'] : [];
        if ($nodes === []) {
            return '';
        }

        $indexById = [];
        foreach ($this->peers($graph) as $peer) {
            $indexById[(string) $peer['id']] = (int) $peer['n'];
        }

        $cx = $width / 2;
        $cy = $height / 2;
        $hop1 = [];
        $hop2 = [];
        $subject = null;
        foreach ($nodes as $node) {
            if (! is_array($node) || empty($node['id'])) {
                continue;
            }
            $hop = (int) ($node['hop'] ?? 1);
            if ($hop === 0 || ($node['kind'] ?? '') === 'subject') {
                $subject = $node;
                continue;
            }
            if ($hop >= 2) {
                $hop2[] = $node;
            } else {
                $hop1[] = $node;
            }
        }

        $hop1Rx = $forPdf ? 150 : 200;
        $hop1Ry = $forPdf ? 110 : 150;
        $hop2Rx = $forPdf ? 195 : 250;
        $hop2Ry = $forPdf ? 148 : 195;

        $placed = [];
        foreach ($hop1 as $i => $node) {
            $placed[(string) $node['id']] = $this->ringPoint($cx, $cy, $hop1Rx, $hop1Ry, $i, max(count($hop1), 1), -90);
        }
        foreach ($hop2 as $i => $node) {
            $placed[(string) $node['id']] = $this->ringPoint($cx, $cy, $hop2Rx, $hop2Ry, $i, max(count($hop2), 1), -75);
        }
        if (is_array($subject) && ! empty($subject['id'])) {
            $placed[(string) $subject['id']] = [$cx, $cy];
        }

        $markup = '';
        foreach ($edges as $edge) {
            if (! is_array($edge)) {
                continue;
            }
            $from = (string) ($edge['from'] ?? '');
            $to = (string) ($edge['to'] ?? '');
            if (! isset($placed[$from], $placed[$to])) {
                continue;
            }
            $hygiene = (string) ($edge['hygiene'] ?? '');
            $direction = (string) ($edge['direction'] ?? 'in');
            $color = match (true) {
                $hygiene === 'spam' => $this->color('spam', $forPdf),
                $hygiene === 'dust' || ! empty($edge['any_dust']) => $this->color('dust', $forPdf),
                default => $this->color($direction, $forPdf),
            };
            $strokeWidth = ($hygiene === 'spam' || $hygiene === 'dust' || ! empty($edge['any_dust'])) ? 3 : 2;
            $x1 = round($placed[$from][0], 1);
            $y1 = round($placed[$from][1], 1);
            $x2 = round($placed[$to][0], 1);
            $y2 = round($placed[$to][1], 1);
            if ($forPdf) {
                $markup .= sprintf(
                    '<path d="M %s %s L %s %s" fill="none" stroke="%s" stroke-width="%d"></path>',
                    $x1,
                    $y1,
                    $x2,
                    $y2,
                    $color,
                    $strokeWidth
                );
            } else {
                $markup .= sprintf(
                    '<line x1="%s" y1="%s" x2="%s" y2="%s" fill="none" stroke="%s" stroke-width="%s"/>',
                    $x1,
                    $y1,
                    $x2,
                    $y2,
                    $color,
                    $strokeWidth
                );
            }
        }

        foreach (array_merge($hop2, $hop1) as $node) {
            $id = (string) $node['id'];
            $markup .= $this->nodeMarkup(
                $node,
                $placed[$id] ?? [$cx, $cy],
                $cx,
                $cy,
                false,
                $indexById[$id] ?? null,
                $forPdf,
            );
        }
        if (is_array($subject)) {
            $markup .= $this->nodeMarkup($subject, [$cx, $cy], $cx, $cy, true, null, $forPdf);
        }

        if ($forPdf) {
            return '<?xml version="1.0" encoding="UTF-8"?>'
                .'<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'">'
                .'<rect x="0" y="0" width="'.$width.'" height="'.$height.'" fill="#ffffff" stroke="none"></rect>'
                .$markup
                .'</svg>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 '.$width.' '.$height.'" class="w-full h-auto" role="img">'
            .$markup
            .'</svg>';
    }

    /**
     * @param  array<string, mixed>  $graph
     * @return list<array<string, mixed>>
     */
    public function peers(array $graph): array
    {
        $nodes = is_array($graph['nodes'] ?? null) ? $graph['nodes'] : [];
        $edges = is_array($graph['edges'] ?? null) ? $graph['edges'] : [];
        $assets = [];
        foreach ($edges as $edge) {
            if (! is_array($edge)) {
                continue;
            }
            foreach (['from', 'to'] as $side) {
                $id = (string) ($edge[$side] ?? '');
                if ($id === '') {
                    continue;
                }
                $label = $this->edgeAssetLabel($edge);
                if ($label === '') {
                    continue;
                }
                $assets[$id][$label] = true;
            }
        }

        $rows = [];
        foreach ($nodes as $node) {
            if (! is_array($node) || empty($node['id']) || (int) ($node['hop'] ?? 1) === 0) {
                continue;
            }
            $id = (string) $node['id'];
            $kind = (string) ($node['kind'] ?? 'unknown');
            $flags = is_array($node['flags'] ?? null) ? $node['flags'] : [];
            $tone = $this->toneKey($kind, $flags);
            $rows[] = [
                'id' => $id,
                'short' => TronAddress::short($id),
                'explorer' => TronAddress::explorerUrl($id),
                'color' => $this->fillColor($kind, $flags, false),
                'tone' => $tone,
                'status' => $this->statusParts($kind, $flags),
                'in_count' => (int) ($node['in_count'] ?? 0),
                'out_count' => (int) ($node['out_count'] ?? 0),
                'assets' => implode(', ', array_keys($assets[$id] ?? [])),
                'hop' => (int) ($node['hop'] ?? 1),
            ];
        }

        usort($rows, function (array $a, array $b) {
            $rank = ['spam' => 0, 'dust' => 1, 'contract' => 2, 'token' => 3, 'eoa' => 4, 'unknown' => 5];

            return ($rank[$a['tone']] ?? 9) <=> ($rank[$b['tone']] ?? 9)
                ?: ($b['in_count'] + $b['out_count']) <=> ($a['in_count'] + $a['out_count']);
        });

        foreach ($rows as $i => &$row) {
            $row['n'] = $i + 1;
        }
        unset($row);

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $peers
     * @return array<string, string>
     */
    public function legend(array $peers): array
    {
        $present = [];
        foreach ($peers as $peer) {
            if (! is_array($peer)) {
                continue;
            }
            $tone = (string) ($peer['tone'] ?? '');
            if ($tone !== '') {
                $present[$tone] = true;
            }
        }

        $out = [];
        foreach (['spam', 'dust', 'contract', 'token', 'eoa', 'unknown'] as $key) {
            if ($key === 'spam' || $key === 'dust' || isset($present[$key])) {
                $out[$key] = $this->color($key);
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array{0: float, 1: float}  $pos
     */
    private function nodeMarkup(array $node, array $pos, float $cx, float $cy, bool $center, ?int $n, bool $forPdf = false): string
    {
        $id = (string) ($node['id'] ?? '');
        $kind = (string) ($node['kind'] ?? 'unknown');
        $flags = is_array($node['flags'] ?? null) ? $node['flags'] : [];
        $fill = $this->fillColor($kind, $flags, $center, $forPdf);
        $r = $center ? ($forPdf ? 16 : 22) : (((int) ($node['hop'] ?? 1)) >= 2 ? 11 : ($forPdf ? 13 : 15));
        $url = $forPdf ? null : TronAddress::explorerUrl($id);
        $short = htmlspecialchars(TronAddress::short($id), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $cxNode = round($pos[0], 1);
        $cyNode = round($pos[1], 1);
        $stroke = $forPdf ? '#ffffff' : '#eceef2';
        $label = $forPdf ? '#111827' : '#eceef2';
        if ($forPdf) {
            $inner = sprintf(
                '<circle cx="%s" cy="%s" r="%s" fill="%s" stroke="%s" stroke-width="2"></circle>',
                $cxNode,
                $cyNode,
                $r,
                $fill,
                $stroke
            );
        } else {
            $inner = sprintf(
                '<title>%s</title><circle cx="%s" cy="%s" r="%s" fill="%s" stroke="%s" stroke-width="2"/>',
                htmlspecialchars($id, ENT_QUOTES | ENT_XML1, 'UTF-8'),
                $cxNode,
                $cyNode,
                $r,
                $fill,
                $stroke
            );
        }

        $font = $forPdf ? ' font-family="Helvetica"' : '';
        if ($center) {
            $inner .= sprintf(
                '<text x="%s" y="%s" text-anchor="middle" font-size="%s"%s fill="%s">%s</text>',
                round($cx, 1),
                round($cy + $r + ($forPdf ? 16 : 22), 1),
                $forPdf ? '9' : '11',
                $font,
                $label,
                $short
            );
        } else {
            if ($n !== null) {
                $digitFill = $forPdf
                    ? ($fill === self::COLORS['unknown'] ? '#111827' : '#ffffff')
                    : '#0e0e0e';
                $inner .= sprintf(
                    '<text x="%s" y="%s" text-anchor="middle" font-size="%s"%s fill="%s">%s</text>',
                    $cxNode,
                    round($cyNode + 3.5, 1),
                    $n > 9 ? '8' : ($forPdf ? '10' : '11'),
                    $font,
                    $digitFill,
                    $n
                );
            }
            [$lx, $ly, $anchor] = $this->outerLabel($pos[0], $pos[1], $cx, $cy, $r + ($forPdf ? 14 : 16));
            $inner .= sprintf(
                '<text x="%s" y="%s" text-anchor="%s" font-size="%s"%s fill="%s">%s</text>',
                round($lx, 1),
                round($ly, 1),
                $anchor,
                $forPdf ? '8' : '10',
                $font,
                $label,
                $short
            );
        }

        if ($url === null) {
            return $inner;
        }

        return sprintf(
            '<a href="%s" xlink:href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            htmlspecialchars($url, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($url, ENT_QUOTES, 'UTF-8'),
            $inner
        );
    }

    /**
     * @param  list<string>  $flags
     */
    public function fillColor(string $kind, array $flags, bool $center, bool $forPdf = false): string
    {
        if ($center) {
            return $this->color('subject', $forPdf);
        }
        if (in_array('spam', $flags, true) || $kind === 'spam') {
            return $this->color('spam', $forPdf);
        }
        if (in_array('dust', $flags, true)) {
            return $this->color('dust', $forPdf);
        }

        return $this->color($kind, $forPdf);
    }

    private function color(string $key, bool $forPdf = false): string
    {
        $palette = $forPdf ? self::COLORS : self::WEB_COLORS;

        return $palette[$key] ?? $palette['unknown'];
    }

    /**
     * @param  list<string>  $flags
     */
    private function toneKey(string $kind, array $flags): string
    {
        if (in_array('spam', $flags, true) || $kind === 'spam') {
            return 'spam';
        }
        if (in_array('dust', $flags, true)) {
            return 'dust';
        }
        if (in_array($kind, ['eoa', 'contract', 'token', 'unknown'], true)) {
            return $kind;
        }

        return 'unknown';
    }

    /**
     * @param  list<string>  $flags
     * @return list<string>
     */
    private function statusParts(string $kind, array $flags): array
    {
        $parts = [];
        $kindKey = in_array($kind, ['eoa', 'contract', 'token', 'spam', 'unknown'], true) ? $kind : 'unknown';
        if ($kindKey !== 'spam') {
            $parts[] = $kindKey;
        }
        if (in_array('dust', $flags, true)) {
            $parts[] = 'dust';
        }
        if (in_array('spam', $flags, true) || $kind === 'spam') {
            $parts[] = 'spam';
        }

        return array_values(array_unique($parts));
    }

    /**
     * @param  array<string, mixed>  $edge
     */
    private function edgeAssetLabel(array $edge): string
    {
        $asset = (string) ($edge['asset'] ?? '');
        $count = (int) ($edge['count'] ?? 1);
        $hygiene = (string) ($edge['hygiene'] ?? '');
        if ($hygiene === 'dust') {
            return __('aml.graph_kind_dust').' TRX';
        }
        if ($count > 1 && $asset !== '') {
            return $asset.'×'.$count;
        }

        return $asset;
    }

    /**
     * @return array{0: float, 1: float, 2: string}
     */
    private function outerLabel(float $x, float $y, float $cx, float $cy, float $pad): array
    {
        $dx = $x - $cx;
        $dy = $y - $cy;
        $len = hypot($dx, $dy);
        if ($len < 1) {
            return [$x, $y + $pad, 'middle'];
        }
        $lx = $x + ($dx / $len) * $pad;
        $ly = $y + ($dy / $len) * $pad + 4;
        $anchor = $dx > 18 ? 'start' : ($dx < -18 ? 'end' : 'middle');

        return [$lx, $ly, $anchor];
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function ringPoint(float $cx, float $cy, float $rx, float $ry, int $i, int $n, float $startDeg): array
    {
        $angle = deg2rad($startDeg + ($i * 360 / $n));

        return [$cx + $rx * cos($angle), $cy + $ry * sin($angle)];
    }
}
