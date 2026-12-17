<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace Tests\Unit;

use App\Services\Onchain\WalletGraphChart;
use Tests\TestCase;

class WalletGraphChartTest extends TestCase
{
    private function graph(): array
    {
        return [
            'nodes' => [
                ['id' => 'TSubject1111111111111111111111111', 'kind' => 'subject', 'hop' => 0, 'in_count' => 5, 'out_count' => 2, 'flags' => []],
                ['id' => 'TPeerA1111111111111111111111111111', 'kind' => 'eoa', 'hop' => 1, 'in_count' => 3, 'out_count' => 1, 'flags' => []],
                ['id' => 'TPeerB1111111111111111111111111111', 'kind' => 'eoa', 'hop' => 1, 'in_count' => 1, 'out_count' => 0, 'flags' => ['sanctioned']],
                ['id' => 'TDust11111111111111111111111111111', 'kind' => 'eoa', 'hop' => 2, 'in_count' => 0, 'out_count' => 1, 'flags' => ['dust']],
            ],
            'edges' => [
                ['from' => 'TPeerA1111111111111111111111111111', 'to' => 'TSubject1111111111111111111111111', 'asset' => 'USDT', 'count' => 2, 'direction' => 'in', 'hygiene' => 'stable', 'raw' => '100', 'decimals' => 6],
                ['from' => 'TPeerB1111111111111111111111111111', 'to' => 'TSubject1111111111111111111111111', 'asset' => 'TRX', 'count' => 1, 'direction' => 'in', 'hygiene' => 'trx', 'raw' => '1000000', 'decimals' => 6],
                ['from' => 'TDust11111111111111111111111111111', 'to' => 'TPeerA1111111111111111111111111111', 'asset' => 'TRX', 'count' => 1, 'direction' => 'in', 'hygiene' => 'dust', 'raw' => '100', 'decimals' => 6],
            ],
        ];
    }

    public function test_filter_keeps_only_selected_nodes_and_edges(): void
    {
        $chart = new WalletGraphChart;
        $filtered = $chart->filter($this->graph(), ['TSubject1111111111111111111111111', 'TPeerA1111111111111111111111111111']);

        $ids = array_map(fn ($n) => $n['id'], $filtered['nodes']);
        $this->assertEqualsCanonicalizing(['TSubject1111111111111111111111111', 'TPeerA1111111111111111111111111111'], $ids);
        $this->assertCount(1, $filtered['edges']);
        $this->assertSame('USDT', $filtered['edges'][0]['asset']);
    }

    public function test_svg_marks_sanctioned_node_and_edge(): void
    {
        $chart = new WalletGraphChart;
        $svg = $chart->svg($this->graph());

        $this->assertStringContainsString('#ef4444', $svg);
        $this->assertStringContainsString('fill="#ef4444"', $svg);
        $this->assertMatchesRegularExpression('/<text[^>]*>!<\/text>/', $svg);
    }

    public function test_svg_tooltip_has_counts_and_assets(): void
    {
        $chart = new WalletGraphChart;
        $svg = $chart->svg($this->graph());

        $this->assertStringContainsString('⇣3 ⇡1', $svg);
        $this->assertStringContainsString('USDT', $svg);
    }

    public function test_peers_status_includes_sanctioned(): void
    {
        $chart = new WalletGraphChart;
        $peers = $chart->peers($this->graph());
        $sanctioned = collect($peers)->firstWhere('id', 'TPeerB1111111111111111111111111111');

        $this->assertNotNull($sanctioned);
        $this->assertContains('sanctioned', $sanctioned['status']);
        $this->assertSame('#ef4444', $sanctioned['color']);
    }
}
