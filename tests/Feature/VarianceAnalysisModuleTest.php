<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HistoryMonth;
use App\Models\ProjectionResultCache;
use App\Models\ProjectionScenario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VarianceAnalysisModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_variance_analysis_uses_history_actuals_and_saved_projection_balances(): void
    {
        $food = Category::query()->create(['name' => 'Food', 'type' => 'expense']);
        $transport = Category::query()->create(['name' => 'Transportation', 'type' => 'expense']);

        $scenario = ProjectionScenario::query()->create([
            'name' => 'Scenario A',
            'notes' => 'Variance baseline',
            'parameters_json' => [],
        ]);

        ProjectionResultCache::query()->create([
            'scenario_id' => $scenario->id,
            'results_json' => [
                'months' => [
                    [
                        'month' => '2026-06',
                        'opening_coh' => 1000,
                        'net_income' => 2000,
                        'expenses' => 500,
                        'debt_servicing' => 0,
                        'closing_coh' => 2500,
                        'closing_elr' => 300,
                        'closing_epf' => 400,
                    ],
                    [
                        'month' => '2026-07',
                        'closing_coh' => 2600,
                        'closing_elr' => 300,
                        'closing_ivp' => 150,
                        'closing_epf' => 450,
                    ],
                ],
            ],
        ]);

        HistoryMonth::query()->create([
            'month' => '2026-06',
            'closing_coh' => 1234.56,
            'closing_elr' => 222.22,
            'closing_ivp' => 50,
            'closing_epf' => 333.33,
            'expense_breakdown_json' => [
                ['category_id' => $food->id, 'name' => 'Food', 'amount' => 321.10],
                ['category_id' => $transport->id, 'name' => 'Transportation', 'amount' => 88.90],
            ],
            'income_breakdown_json' => [],
        ]);
        HistoryMonth::query()->create([
            'month' => '2026-07',
            'closing_coh' => 500,
            'closing_elr' => 0,
            'closing_epf' => 450,
        ]);

        $this->get(route('variance-analysis.index'))->assertOk()
            ->assertSee('for="actualClosingIvp"', false)
            ->assertSee('for="actualWbp"', false)
            ->assertSeeInOrder([
                'id="th-coh"',
                'id="th-elr"',
                'id="th-ivp"',
                'id="th-epf"',
                'id="th-lfp"',
                'id="th-wbp"',
                'id="th-tfp"',
            ], false)
            ->assertSee('<td colspan="8"', false)
            ->assertDontSee('Projected · Variance')
            ->assertDontSee('Actual / Projected');

        $response = $this->travelTo(now()->setDate(2026, 7, 1)->startOfDay(), fn () => $this->getJson(
            route('variance-analysis.scenarios.show', ['scenario' => $scenario]),
        ));

        $response->assertOk();
        $response->assertJsonPath('current_month', '2026-07');
        $response->assertJsonPath('expense_categories.0.id', $food->id);
        $response->assertJsonPath('history_months.0.month', '2026-06');
        $response->assertJsonPath('history_months.0.expense_breakdown.0.category_id', $food->id);
        $response->assertJsonPath('history_months.0.expense_breakdown.0.amount', 321.10);
        $response->assertJsonPath('history_months.0.expense_breakdown.1.category_id', $transport->id);
        $response->assertJsonPath('history_months.0.expense_breakdown.1.amount', 88.90);

        $response->assertJsonPath('actual_months.0.closing_coh', 1234.56);
        $response->assertJsonPath('actual_months.0.closing_elr', 222.22);
        $response->assertJsonPath('actual_months.0.closing_ivp', 50);
        $response->assertJsonPath('actual_months.0.closing_epf', 333.33);
        $response->assertJsonPath('actual_months.0.closing_lfp', 1456.78);
        $response->assertJsonPath('actual_months.0.closing_wbp', 383.33);
        $response->assertJsonPath('actual_months.0.closing_tfp', 1840.11);
        $response->assertJsonPath('actual_months.0.expenses', 410);
        $response->assertJsonPath('actual_months.1.closing_ivp', null);
        $response->assertJsonPath('actual_months.1.closing_wbp', null);
        $response->assertJsonPath('actual_months.1.closing_tfp', 950);
        $response->assertJsonPath('projected_months.0.closing_ivp', 0);
        $response->assertJsonPath('projected_months.0.closing_wbp', 400);
        $response->assertJsonPath('projected_months.0.closing_tfp', 3200);
        $response->assertJsonPath('projected_months.1.closing_ivp', 150);
        $response->assertJsonPath('projected_months.1.closing_lfp', 2900);
        $response->assertJsonPath('projected_months.1.closing_wbp', 600);
        $response->assertJsonPath('projected_months.1.closing_tfp', 3500);
    }
}
