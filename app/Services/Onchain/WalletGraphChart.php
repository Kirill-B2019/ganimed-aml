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
        'sanctioned' => '#dc2626',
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
        'sanctioned' => '#ef4444',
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

        return '<img src="'.str_replace('\\', '/', $path).'" width="520" height="400" alt="">';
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

        $subjectId = is_array($subject) ? (string) ($subject['id'] ?? '') : '';
        $placed = $this->layoutPositions($hop1, $hop2, $edges, $subjectId, $cx, $cy, $width, $height, $forPdf);

        $flagsById = [];
        $assetsById = [];
        foreach ($nodes as $node) {
            if (! is_array($node) || empty($node['id'])) {
                continue;
            }
            $nid = (string) $node['id'];
            $flagsById[$nid] = is_array($node['flags'] ?? null) ? $node['flags'] : [];
        }
        foreach ($edges as $edge) {
            if (! is_array($edge)) {
                continue;
            }
            $assetLabel = $this->edgeAssetLabel($edge);
            if ($assetLabel === '') {
                continue;
            }
            foreach (['from', 'to'] as $side) {
                $eid = (string) ($edge[$side] ?? '');
                if ($eid !== '') {
                    $assetsById[$eid][$assetLabel] = true;
                }
            }
        }

        $markup = '';
        $edgeIdx = 0;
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
            $edgeSanctioned = in_array('sanctioned', $flagsById[$from] ?? [], true)
                || in_array('sanctioned', $flagsById[$to] ?? [], true);
            $color = match (true) {
                $edgeSanctioned => $this->color('sanctioned', $forPdf),
                $hygiene === 'spam' => $this->color('spam', $forPdf),
                $hygiene === 'dust' || ! empty($edge['any_dust']) => $this->color('dust', $forPdf),
                default => $this->color($direction, $forPdf),
            };
            $strokeWidth = ($edgeSanctioned || $hygiene === 'spam' || $hygiene === 'dust' || ! empty($edge['any_dust'])) ? 3 : 2;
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
                $len = hypot($x2 - $x1, $y2 - $y1);
                $off = ($edgeIdx % 2 === 0 ? 1 : -1) * min(14.0, $len * 0.08);
                $nx = $len > 0 ? -($y2 - $y1) / $len : 0.0;
                $ny = $len > 0 ? ($x2 - $x1) / $len : 0.0;
                $qx = round(($x1 + $x2) / 2 + $nx * $off, 1);
                $qy = round(($y1 + $y2) / 2 + $ny * $off, 1);
                $markup .= sprintf(
                    '<path d="M %s %s Q %s %s %s %s" fill="none" stroke="%s" stroke-width="%s"/>',
                    $x1,
                    $y1,
                    $qx,
                    $qy,
                    $x2,
                    $y2,
                    $color,
                    $strokeWidth
                );
            }
            $edgeIdx++;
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
                $this->tooltip($id, $node, $flagsById, $assetsById),
            );
        }
        if (is_array($subject)) {
            $markup .= $this->nodeMarkup($subject, [$cx, $cy], $cx, $cy, true, null, $forPdf, $this->tooltip((string) ($subject['id'] ?? ''), $subject, $flagsById, $assetsById));
        }

        // Side captions: incoming peers left, outgoing right.
        $inN = 0;
        $outN = 0;
        foreach ($hop1 as $node) {
            $p = $placed[(string) $node['id']] ?? null;
            if ($p === null) {
                continue;
            }
            if ($p[0] < $cx) {
                $inN++;
            } else {
                $outN++;
            }
        }
        $sideCaption = '';
        if ($inN > 0 || $outN > 0) {
            $capFont = $forPdf ? ' font-family="Helvetica"' : '';
            $capFill = $forPdf ? '#6b7280' : '#8b93a1';
            if ($inN > 0) {
                $sideCaption .= sprintf(
                    '<text x="%s" y="%s" text-anchor="middle" font-size="%s"%s fill="%s" letter-spacing="1">%s</text>',
                    (int) round($width * 0.20),
                    $forPdf ? 16 : 22,
                    $forPdf ? '8' : '10',
                    $capFont,
                    $capFill,
                    htmlspecialchars('⇣ '.__('aml.graph_side_in'), ENT_QUOTES | ENT_XML1, 'UTF-8')
                );
            }
            if ($outN > 0) {
                $sideCaption .= sprintf(
                    '<text x="%s" y="%s" text-anchor="middle" font-size="%s"%s fill="%s" letter-spacing="1">%s</text>',
                    (int) round($width * 0.80),
                    $forPdf ? 16 : 22,
                    $forPdf ? '8' : '10',
                    $capFont,
                    $capFill,
                    htmlspecialchars('⇡ '.__('aml.graph_side_out'), ENT_QUOTES | ENT_XML1, 'UTF-8')
                );
            }
        }

        if ($forPdf) {
            return '<?xml version="1.0" encoding="UTF-8"?>'
                .'<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'">'
                .'<rect x="0" y="0" width="'.$width.'" height="'.$height.'" fill="#ffffff" stroke="none"></rect>'
                .$sideCaption
                .$markup
                .'</svg>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 '.$width.' '.$height.'" class="w-full h-auto" role="img">'
            .$sideCaption
            .$markup
            .'</svg>';
    }

    /**
     * Keep only the given node ids and edges between them.
     *
     * @param  array<string, mixed>  $graph
     * @param  list<string>  $keepIds
     * @return array<string, mixed>
     */
    public function filter(array $graph, array $keepIds): array
    {
        $keep = array_fill_keys($keepIds, true);
        $nodes = array_values(array_filter(
            is_array($graph['nodes'] ?? null) ? $graph['nodes'] : [],
            fn ($n) => is_array($n) && isset($keep[(string) ($n['id'] ?? '')]),
        ));
        $edges = array_values(array_filter(
            is_array($graph['edges'] ?? null) ? $graph['edges'] : [],
            fn ($e) => is_array($e)
                && isset($keep[(string) ($e['from'] ?? '')])
                && isset($keep[(string) ($e['to'] ?? '')]),
        ));

        return [
            'nodes' => $nodes,
            'edges' => $edges,
            'truncated' => (bool) ($graph['truncated'] ?? false),
            'pending' => (bool) ($graph['pending'] ?? false),
        ];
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
        foreach (['sanctioned', 'spam', 'dust', 'contract', 'token', 'eoa', 'unknown'] as $key) {
            if ($key === 'spam' || $key === 'dust' || isset($present[$key])) {
                $out[$key] = $this->color($key);
            }
        }

        return $out;
    }

    /**
     * Rich hover tooltip: address, tx counts, assets, flags.
     *
     * @param  array<string, mixed>  $node
     * @param  array<string, list<string>>  $flagsById
     * @param  array<string, array<string, true>>  $assetsById
     */
    private function tooltip(string $id, array $node, array $flagsById, array $assetsById): string
    {
        $parts = [$id];
        $in = (int) ($node['in_count'] ?? 0);
        $out = (int) ($node['out_count'] ?? 0);
        if ($in > 0 || $out > 0) {
            $parts[] = '⇣'.$in.' ⇡'.$out;
        }
        $assets = array_keys($assetsById[$id] ?? []);
        if ($assets !== []) {
            $parts[] = implode(', ', $assets);
        }
        $flags = $flagsById[$id] ?? (is_array($node['flags'] ?? null) ? $node['flags'] : []);
        $flagLabels = [];
        foreach ($flags as $flag) {
            $flag = (string) $flag;
            $key = 'aml.graph_kind_'.$flag;
            $label = __($key);
            $flagLabels[] = $label !== $key ? $label : $flag;
        }
        if ($flagLabels !== []) {
            $parts[] = implode(', ', $flagLabels);
        }

        return implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array{0: float, 1: float}  $pos
     */
    private function nodeMarkup(array $node, array $pos, float $cx, float $cy, bool $center, ?int $n, bool $forPdf = false, ?string $tooltip = null): string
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
                htmlspecialchars($tooltip ?? $id, ENT_QUOTES | ENT_XML1, 'UTF-8'),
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

        if (! $center) {
            $inner .= $this->riskBadgeMarkup($node, $pos, $r, $forPdf);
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
     * Small risk badge ("!") drawn on risky peer nodes.
     *
     * @param  array<string, mixed>  $node
     * @param  array{0: float, 1: float}  $pos
     */
    private function riskBadgeMarkup(array $node, array $pos, float $r, bool $forPdf): string
    {
        $flags = is_array($node['flags'] ?? null) ? $node['flags'] : [];
        if (array_intersect($flags, ['sanctioned', 'spam']) === []) {
            return '';
        }
        $bx = round($pos[0] + $r - 2, 1);
        $by = round($pos[1] - $r + 2, 1);
        $font = $forPdf ? ' font-family="Helvetica"' : '';
        $stroke = $forPdf ? '#ffffff' : '#eceef2';

        return sprintf(
            '<circle cx="%s" cy="%s" r="5.5" fill="#ef4444" stroke="%s" stroke-width="1.5"/>'
            .'<text x="%s" y="%s" text-anchor="middle" font-size="8" font-weight="bold"%s fill="#ffffff">!</text>',
            $bx,
            $by,
            $stroke,
            $bx,
            round($by + 2.8, 1),
            $font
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
        if (in_array('sanctioned', $flags, true)) {
            return $this->color('sanctioned', $forPdf);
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
        if (in_array('sanctioned', $flags, true)) {
            return 'sanctioned';
        }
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
        if (in_array('sanctioned', $flags, true)) {
            $parts[] = 'sanctioned';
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
     * Mind-map layout: subject in the center, incoming peers on the left,
     * outgoing on the right; hop-2 peers sit outward next to their hop-1 anchor.
     *
     * @param  list<array<string, mixed>>  $hop1
     * @param  list<array<string, mixed>>  $hop2
     * @param  list<array<string, mixed>>  $edges
     * @return array<string, array{0: float, 1: float}>
     */
    private function layoutPositions(array $hop1, array $hop2, array $edges, string $subjectId, float $cx, float $cy, int $width, int $height, bool $forPdf): array
    {
        $placed = [];
        if ($subjectId !== '') {
            $placed[$subjectId] = [$cx, $cy];
        }

        $hop1Ids = [];
        foreach ($hop1 as $node) {
            $hop1Ids[(string) $node['id']] = true;
        }

        // Flow weights of each hop-1 peer relative to the subject.
        $inW = [];
        $outW = [];
        foreach ($edges as $edge) {
            if (! is_array($edge)) {
                continue;
            }
            $from = (string) ($edge['from'] ?? '');
            $to = (string) ($edge['to'] ?? '');
            $w = max(1, (int) ($edge['count'] ?? 1));
            if (($edge['hygiene'] ?? '') === 'dust' || ! empty($edge['any_dust'])) {
                $w = max(1, (int) round($w * 0.3));
            }
            if ($subjectId === '') {
                continue;
            }
            if ($to === $subjectId && isset($hop1Ids[$from])) {
                $inW[$from] = ($inW[$from] ?? 0) + $w;
            } elseif ($from === $subjectId && isset($hop1Ids[$to])) {
                $outW[$to] = ($outW[$to] ?? 0) + $w;
            }
        }

        // Split hop-1 peers into incoming (left) / outgoing (right) columns.
        $sides = ['in' => [], 'out' => []];
        foreach ($hop1 as $node) {
            $id = (string) $node['id'];
            $iw = $inW[$id] ?? 0;
            $ow = $outW[$id] ?? 0;
            if ($iw === $ow) {
                $side = count($sides['in']) <= count($sides['out']) ? 'in' : 'out';
            } else {
                $side = $iw > $ow ? 'in' : 'out';
            }
            $sides[$side][] = ['node' => $node, 'w' => $iw + $ow];
        }
        foreach ($sides as &$list) {
            usort($list, fn ($a, $b) => $b['w'] <=> $a['w']);
        }
        unset($list);

        $top = $forPdf ? 34 : 48;
        $bottom = $height - ($forPdf ? 40 : 56);
        $leftX = (int) round($width * 0.20);
        $rightX = (int) round($width * 0.80);
        $sideOf = [];

        foreach (['in' => $leftX, 'out' => $rightX] as $side => $x) {
            $list = $sides[$side];
            $n = count($list);
            if ($n === 0) {
                continue;
            }
            $avail = max(10.0, $bottom - $top);
            $step = $n > 1 ? min($forPdf ? 52.0 : 58.0, $avail / ($n - 1)) : 0.0;
            $startY = $cy - ($step * ($n - 1)) / 2;
            $startY = max($top, min($startY, $bottom - $step * ($n - 1)));
            foreach ($list as $i => $item) {
                $id = (string) $item['node']['id'];
                $placed[$id] = [(float) $x, round($startY + $i * $step, 1)];
                $sideOf[$id] = $side;
            }
        }

        // Hop-2 peers: outward of their hop-1 anchor on the same side.
        $perAnchor = [];
        $hop2Index = [];
        foreach ($hop2 as $i => $node) {
            $hop2Index[(string) $node['id']] = $i;
        }
        foreach ($hop2 as $node) {
            $id = (string) $node['id'];
            $anchor = null;
            foreach ($edges as $edge) {
                if (! is_array($edge)) {
                    continue;
                }
                $from = (string) ($edge['from'] ?? '');
                $to = (string) ($edge['to'] ?? '');
                if ($from === $id && isset($hop1Ids[$to])) {
                    $anchor = $to;
                    break;
                }
                if ($to === $id && isset($hop1Ids[$from])) {
                    $anchor = $from;
                    break;
                }
            }
            $side = $anchor !== null ? ($sideOf[$anchor] ?? 'out') : 'out';
            $k = $perAnchor[$anchor ?? $id] = ($perAnchor[$anchor ?? $id] ?? -1) + 1;
            if ($anchor !== null && isset($placed[$anchor])) {
                [$ax, $ay] = $placed[$anchor];
                $dir = $side === 'in' ? -1 : 1;
                $x = $ax + $dir * ($forPdf ? 56 : 70);
                $y = $ay + (($k % 2 === 0 ? 1 : -1) * (int) ceil(($k + 1) / 2)) * ($forPdf ? 18 : 22);
                $placed[$id] = [$x, $y];
            } else {
                // No anchor: park on the outer edge, alternating sides.
                $n = count($hop2);
                $idx = $hop2Index[$id] ?? 0;
                $dir = $idx % 2 === 0 ? -1 : 1;
                $x = $width * ($dir < 0 ? 0.08 : 0.92);
                $y = $top + ($n > 1 ? ($idx * ($bottom - $top)) / max(1, $n - 1) : ($bottom - $top) / 2);
                $placed[$id] = [(float) $x, round($y, 1)];
            }
        }

        return $placed;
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

}
