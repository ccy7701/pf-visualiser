<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ProjectionScenario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectionModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_projection_endpoints_run_save_load_and_compare(): void
    {
        $expenseCategories = Category::query()->insertGetId([
            'name' => 'Food',
            'type' => 'expense',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $transportCategory = Category::query()->insertGetId([
            'name' => 'Transportation',
            'type' => 'expense',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('projection.index'))
            ->assertOk()
            ->assertSee('Scenario Comparison')
            ->assertSee('Contributions')
            ->assertSee('id="tab-investments"', false)
            ->assertSee('Opening balance (RM)')
            ->assertSee('Monthly DCA (RM)')
            ->assertSee('Assumed annual return (%)')
            ->assertSee('Investment gain/loss')
            ->assertSee('id="addSalaryContributionBtn"', false)
            ->assertDontSee('Include SOCSO L24 from June 2026')
            ->assertDontSee('Employee EPF (%)')
            ->assertDontSee('Employer EPF (%)')
            ->assertDontSee('Shared-range final TFP')
            ->assertDontSee('<th>Advantage</th>', false);

        $payload = $this->payload($expenseCategories, $transportCategory);

        $runResponse = $this->postJson(route('projection.run'), $payload);
        $runResponse->assertOk();
        $runResponse->assertJsonPath('months.0.month', '2026-06');
        $runResponse->assertJsonPath('summary.final_ivp', 0);
        $runResponse->assertJsonPath(
            'summary.final_tfp',
            $runResponse->json('summary.final_coh') + $runResponse->json('summary.final_elr') + $runResponse->json('summary.final_epf')
        );

        $contributionPayload = $payload;
        unset($contributionPayload['epf'], $contributionPayload['employment']['socso_l24_enabled']);
        $contributionPayload['employment']['salary_schedules'][0]['contributions'] = [
            ['type' => 'employee_epf', 'rate_percent' => 11],
            ['type' => 'employer_epf', 'rate_percent' => 13],
            ['type' => 'socso'],
            ['type' => 'eis'],
            ['type' => 'custom', 'name' => 'Company insurance', 'amount' => 85],
        ];
        $contributionPayload['employment']['salary_schedules'][1]['contributions'] = [];
        $this->postJson(route('projection.run'), $contributionPayload)
            ->assertOk()
            ->assertJsonPath('months.1.custom_contributions', 85);

        $waivedPayload = $payload;
        $waivedPayload['ptptn'] = [
            'waiver_granted' => true,
            'monthly_repayment' => 120,
            'repayment_start_month' => '2026-06',
            'interim_payment_months' => 2,
        ];
        $this->postJson(route('projection.run'), $waivedPayload)
            ->assertOk()
            ->assertJsonPath('months.0.ptptn', 120)
            ->assertJsonPath('months.1.ptptn', 120)
            ->assertJsonPath('months.2.ptptn', 0);

        unset($waivedPayload['ptptn']['interim_payment_months']);
        $this->postJson(route('projection.run'), $waivedPayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ptptn.interim_payment_months');

        $saveResponse = $this->postJson(route('projection.scenarios.save'), array_merge([
            'name' => 'Scenario A',
            'notes' => 'Base case',
        ], $payload));

        $saveResponse->assertOk();
        $scenarioAId = $saveResponse->json('scenario.id');

        $this->assertDatabaseHas('projection_scenarios', [
            'id' => $scenarioAId,
            'name' => 'Scenario A',
        ]);

        $this->assertDatabaseHas('projection_results_cache', [
            'scenario_id' => $scenarioAId,
        ]);

        $showResponse = $this->getJson(route('projection.scenarios.show', ['scenario' => $scenarioAId]));
        $showResponse->assertOk();
        $showResponse->assertJsonPath('scenario.name', 'Scenario A');

        $updatedPayload = $payload;
        $updatedPayload['scenario']['starting_coh'] = 321;
        $updateResponse = $this->postJson(route('projection.scenarios.save'), array_merge([
            'scenario_id' => $scenarioAId,
            'name' => 'Scenario A',
            'notes' => 'Base case revised',
        ], $updatedPayload));
        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('message', 'Scenario updated successfully.');
        $this->assertSame($scenarioAId, $updateResponse->json('scenario.id'));
        $this->assertDatabaseCount('projection_scenarios', 1);

        $secondPayload = $payload;
        $secondPayload['scenario']['starting_coh'] = 1000;
        $secondPayload['scenario']['end_month'] = '2026-09';
        $secondPayload['investments'] = [['name' => 'Fund', 'opening_balance' => 50, 'monthly_dca' => 25]];

        $scenarioB = ProjectionScenario::query()->create([
            'name' => 'Scenario B',
            'parameters_json' => $secondPayload,
            'notes' => 'Alternative',
        ]);

        $compareResponse = $this->postJson(route('projection.compare'), [
            'scenario_ids' => [$scenarioAId, $scenarioB->id],
        ]);

        $compareResponse->assertOk();
        $compareResponse->assertJsonCount(2, 'comparisons');
        $compareResponse->assertJsonCount(3, 'comparisons.0.result.months');
        $compareResponse->assertJsonCount(4, 'comparisons.1.result.months');
        $compareResponse->assertJsonPath('comparisons.0.result.months.0.month', '2026-06');
        $compareResponse->assertJsonPath('comparisons.1.result.months.3.month', '2026-09');
        $compareResponse->assertJsonPath('comparisons.1.result.months.3.closing_ivp', 150);
    }

    public function test_investment_dca_transfers_cash_into_ivp_and_survives_saving_a_scenario(): void
    {
        $payload = $this->payload(1, 2);
        $baseline = $this->postJson(route('projection.run'), $payload)->assertOk();
        $payload['investments'] = [
            ['name' => 'Index fund', 'opening_balance' => 250.50, 'monthly_dca' => 100.25],
            ['name' => 'Bond fund', 'opening_balance' => 49.50, 'monthly_dca' => 24.75],
        ];
        $this->postJson(route('projection.run'), $payload)
            ->assertOk()
            ->assertJsonPath('summary.final_ivp', 675);

        $save = $this->postJson(route('projection.scenarios.save'), ['name' => 'With investments', ...$payload])
            ->assertOk();

        $matchesAmount = fn (int|float $expected): \Closure => fn (int|float $actual): bool => (float) $actual === round($expected, 2);
        $this->getJson(route('projection.scenarios.show', ['scenario' => $save->json('scenario.id')]))
            ->assertOk()
            ->assertJsonPath('scenario.parameters_json.investments', array_map(
                fn (array $investment): array => [...$investment, 'annual_return_percent' => 0],
                $payload['investments'],
            ))
            ->assertJsonPath('result.months.0.opening_ivp', 300)
            ->assertJsonPath('result.months.0.closing_ivp', 425)
            ->assertJsonPath('result.months.0.investment_dca', 125)
            ->assertJsonPath('result.months.0.investment_gain_loss', 0)
            ->assertJsonPath('result.months.0.closing_coh', $matchesAmount($baseline->json('months.0.closing_coh') - 125))
            ->assertJsonPath('result.months.0.expenses', $baseline->json('months.0.expenses'))
            ->assertJsonPath('result.months.2.opening_ivp', 550)
            ->assertJsonPath('result.summary.final_ivp', 675)
            ->assertJsonPath('result.summary.final_wbp', $matchesAmount($baseline->json('summary.final_epf') + 675))
            ->assertJsonPath('result.summary.final_tfp', $matchesAmount($baseline->json('summary.final_tfp') + 300));

        $payload['investments'][0]['monthly_dca'] = -1;
        $this->postJson(route('projection.run'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('investments.0.monthly_dca');
    }

    public function test_projection_compounds_each_investments_return_before_adding_month_end_dca(): void
    {
        $payload = $this->payload(1, 2);
        $payload['investments'] = [
            ['name' => 'Growth fund', 'opening_balance' => 1000, 'monthly_dca' => 100, 'annual_return_percent' => 12.68],
            ['name' => 'Declining fund', 'opening_balance' => 500, 'monthly_dca' => 0, 'annual_return_percent' => -11.36],
        ];
        $saved = $this->postJson(route('projection.scenarios.save'), ['name' => 'With returns', ...$payload])->assertOk();
        $projection = $this->getJson(route('projection.scenarios.show', ['scenario' => $saved->json('scenario.id')]))
            ->assertOk()
            ->assertJsonPath('scenario.parameters_json.investments', $payload['investments'])
            ->assertJsonPath('result.months.0.investment_dca', 100)
            ->assertJsonPath('result.months.0.investment_gain_loss', 5)
            ->assertJsonPath('result.months.1.investment_gain_loss', 6.15)
            ->assertJsonPath('result.months.2.investment_gain_loss', 7.31)
            ->assertJsonPath('result.summary.final_ivp', 1818.46);

        $payload['investments'] = array_map(
            fn (array $investment): array => [...$investment, 'annual_return_percent' => 0],
            $payload['investments'],
        );
        $flat = $this->postJson(route('projection.run'), $payload)->assertOk();
        $projection->assertJsonPath('result.summary.final_coh', $flat->json('summary.final_coh'))
            ->assertJsonPath('result.summary.final_wbp', round($flat->json('summary.final_wbp') + 18.46, 2))
            ->assertJsonPath('result.summary.final_tfp', round($flat->json('summary.final_tfp') + 18.46, 2));

        $payload['investments'][0]['annual_return_percent'] = -100.01;
        $this->postJson(route('projection.run'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('investments.0.annual_return_percent');
    }

    private function payload(int $foodCategoryId, int $transportCategoryId): array
    {
        return [
            'scenario' => [
                'start_month' => '2026-06',
                'end_month' => '2026-08',
                'starting_coh' => 0,
                'starting_elr' => 0,
                'starting_epf' => 0,
            ],
            'employment' => [
                'salary_schedules' => [
                    [
                        'start_month' => '2026-06',
                        'end_month' => '2026-08',
                        'monthly_gross_salary' => 1800,
                        'note' => 'Probation',
                    ],
                    [
                        'start_month' => '2026-09',
                        'end_month' => null,
                        'monthly_gross_salary' => 2200,
                        'note' => 'Confirmed',
                    ],
                ],
                'salary_paid_in_arrears' => true,
                'socso_l24_enabled' => false,
            ],
            'cost_of_living' => [
                'budgets' => [
                    'bcol' => [
                        'category_allocations' => [
                            ['category_id' => $foodCategoryId, 'name' => 'Food', 'amount' => 500],
                            ['category_id' => $transportCategoryId, 'name' => 'Transportation', 'amount' => 200],
                        ],
                    ],
                    'fcol_lite' => [
                        'category_allocations' => [
                            ['category_id' => $foodCategoryId, 'name' => 'Food', 'amount' => 650],
                            ['category_id' => $transportCategoryId, 'name' => 'Transportation', 'amount' => 250],
                        ],
                    ],
                    'fcol_max' => [
                        'category_allocations' => [
                            ['category_id' => $foodCategoryId, 'name' => 'Food', 'amount' => 850],
                            ['category_id' => $transportCategoryId, 'name' => 'Transportation', 'amount' => 350],
                        ],
                    ],
                ],
                'monthly_budget_selection' => [
                    ['month' => '2026-07', 'budget' => 'fcol_lite'],
                    ['month' => '2026-08', 'budget' => 'fcol_max'],
                ],
            ],
            'ptptn' => [
                'waiver_granted' => false,
                'monthly_repayment' => 120,
                'repayment_start_month' => '2026-08',
                'interim_payment_months' => null,
            ],
            'bnpl' => [
                [
                    'month' => '2026-06',
                    'amount' => 150,
                    'note' => 'Phone',
                ],
                [
                    'month' => '2026-07',
                    'amount' => 150,
                    'note' => 'Phone',
                ],
                [
                    'month' => '2026-08',
                    'amount' => 150,
                    'note' => 'Phone',
                ],
            ],
            'events' => [
                [
                    'month' => '2026-08',
                    'type' => 'one_off_expense',
                    'amount' => 500,
                    'note' => 'Laptop repair',
                ],
            ],
            'elr' => [
                'schedules' => [
                    [
                        'start_month' => '2026-06',
                        'end_month' => '2026-08',
                        'amount' => 50,
                    ],
                ],
                'note' => '',
                'compound_interest_enabled' => false,
                'annual_interest_rate_percent' => 0,
            ],
            'epf' => [
                'employee_rate_percent' => 11.0,
                'employer_rate_percent' => 13.0,
            ],
        ];
    }
}
