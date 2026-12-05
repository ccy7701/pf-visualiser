<?php

namespace App\Http\Controllers;

use App\Models\HistoryMonth;
use App\Models\ProjectionActualMonth;
use App\Models\ProjectionScenario;
use App\Models\Setting;
use App\Support\CategoryCatalog;
use App\Services\ProjectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VarianceAnalysisController extends Controller
{
    public function __construct(private readonly ProjectionService $projectionService)
    {
    }

    public function index(): View
    {
        return view('variance-analysis', [
            'theme' => Setting::getValue('theme', 'light'),
            'expenseCategories' => CategoryCatalog::forType('expense'),
            'scenarios' => ProjectionScenario::query()
                ->latest('updated_at')
                ->limit(50)
                ->get(['id', 'name', 'notes', 'updated_at']),
        ]);
    }

    public function showScenario(ProjectionScenario $scenario): JsonResponse
    {
        $result = $scenario->resultCache?->results_json;

        if (! is_array($result)) {
            $payload = is_array($scenario->parameters_json) ? $scenario->parameters_json : [];
            $result = $this->projectionService->project($payload);
            $scenario->resultCache()->updateOrCreate([], ['results_json' => $result]);
        }

        $projectedMonths = array_values(array_map(function (array $row): array {
            return [
                'month' => (string) ($row['month'] ?? ''),
                'opening_coh' => (float) ($row['opening_coh'] ?? 0),
                'net_income' => (float) ($row['net_income'] ?? 0),
                'expenses' => (float) ($row['expenses'] ?? 0),
                'debt_servicing' => (float) ($row['debt_servicing'] ?? 0),
                ...$this->positions(
                    (float) ($row['closing_coh'] ?? 0),
                    (float) ($row['closing_elr'] ?? 0),
                    (float) ($row['closing_ivp'] ?? 0),
                    (float) ($row['closing_epf'] ?? 0),
                ),
            ];
        }, array_filter($result['months'] ?? [], fn ($row) => is_array($row))));
        $expenseCategories = CategoryCatalog::forType('expense');
        $projectedMonthKeys = collect($projectedMonths)
            ->pluck('month')
            ->filter()
            ->values();
        $historyByMonth = HistoryMonth::query()
            ->whereIn('month', $projectedMonthKeys)
            ->get(['month', 'expense_breakdown_json'])
            ->map(fn (HistoryMonth $month): array => [
                'month' => $month->month,
                'expense_breakdown' => CategoryCatalog::normalizeBreakdown($month->expense_breakdown_json ?? [], $expenseCategories),
            ])
            ->values();

        $actualMonths = HistoryMonth::query()
            ->whereIn('month', $projectedMonthKeys)
            ->orderBy('month')
            ->get([
                'month',
                'closing_coh',
                'closing_elr',
                'closing_ivp',
                'closing_epf',
                'expense_breakdown_json',
            ])
            ->map(fn (HistoryMonth $month): array => [
                'month' => $month->month,
                'opening_coh' => null,
                'net_income' => null,
                'expenses' => CategoryCatalog::breakdownTotal(
                    CategoryCatalog::normalizeBreakdown($month->expense_breakdown_json ?? [], $expenseCategories)
                ),
                'debt_servicing' => null,
                ...$this->positions(
                    $month->closing_coh !== null ? (float) $month->closing_coh : null,
                    $month->closing_elr !== null ? (float) $month->closing_elr : null,
                    $month->closing_ivp !== null ? (float) $month->closing_ivp : null,
                    $month->closing_epf !== null ? (float) $month->closing_epf : null,
                ),
                'expense_breakdown' => CategoryCatalog::normalizeBreakdown($month->expense_breakdown_json ?? [], $expenseCategories),
                'notes' => null,
            ])
            ->values();

        return response()->json([
            'current_month' => now()->format('Y-m'),
            'scenario' => [
                'id' => $scenario->id,
                'name' => $scenario->name,
                'notes' => $scenario->notes,
                'updated_at' => $scenario->updated_at?->toDateTimeString(),
            ],
            'expense_categories' => $expenseCategories->values(),
            'history_months' => $historyByMonth,
            'projected_months' => $projectedMonths,
            'actual_months' => $actualMonths,
        ]);
    }

    private function positions(?float $coh, ?float $elr, ?float $ivp, ?float $epf): array
    {
        return [
            'closing_coh' => $coh,
            'closing_elr' => $elr,
            'closing_ivp' => $ivp,
            'closing_epf' => $epf,
            'closing_lfp' => $coh !== null && $elr !== null ? round($coh + $elr, 2) : null,
            'closing_wbp' => $ivp !== null && $epf !== null ? round($ivp + $epf, 2) : null,
            'closing_tfp' => round(($coh ?? 0) + ($elr ?? 0) + ($ivp ?? 0) + ($epf ?? 0), 2),
        ];
    }

    public function saveActuals(Request $request, ProjectionScenario $scenario): JsonResponse
    {
        $validated = validator($request->all(), [
            'actuals' => ['required', 'array'],
            'actuals.*.month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'actuals.*.opening_coh' => ['nullable', 'numeric'],
            'actuals.*.net_income' => ['nullable', 'numeric'],
            'actuals.*.expenses' => ['nullable', 'numeric'],
            'actuals.*.debt_servicing' => ['nullable', 'numeric'],
            'actuals.*.closing_coh' => ['nullable', 'numeric'],
            'actuals.*.closing_elr' => ['nullable', 'numeric', 'min:0'],
            'actuals.*.closing_epf' => ['nullable', 'numeric', 'min:0'],
            'actuals.*.expense_breakdown' => ['nullable', 'array'],
            'actuals.*.expense_breakdown.*.category_id' => ['required_with:actuals.*.expense_breakdown', 'string', 'max:120'],
            'actuals.*.expense_breakdown.*.name' => ['required_with:actuals.*.expense_breakdown', 'string', 'max:120'],
            'actuals.*.expense_breakdown.*.amount' => ['required_with:actuals.*.expense_breakdown', 'numeric', 'min:0'],
            'actuals.*.notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        foreach ($validated['actuals'] as $row) {
            ProjectionActualMonth::query()->updateOrCreate(
                [
                    'scenario_id' => $scenario->id,
                    'month' => $row['month'],
                ],
                [
                    'opening_coh' => $row['opening_coh'] ?? null,
                    'net_income' => $row['net_income'] ?? null,
                    'expenses' => $row['expenses'] ?? null,
                    'debt_servicing' => $row['debt_servicing'] ?? null,
                    'closing_coh' => $row['closing_coh'] ?? null,
                    'closing_elr' => $row['closing_elr'] ?? null,
                    'closing_epf' => $row['closing_epf'] ?? null,
                    'expense_breakdown_json' => $row['expense_breakdown'] ?? [],
                    'notes' => $row['notes'] ?? null,
                ]
            );
        }

        return response()->json([
            'message' => 'Actual values saved successfully.',
        ]);
    }
}
