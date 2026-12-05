<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>History</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        (function () {
            const savedTheme = localStorage.getItem('theme') || @json($theme ?? 'light');
            document.documentElement.setAttribute('data-bs-theme', savedTheme);
        })();
    </script>
    <link href="{{ asset('css/projection.css') }}" rel="stylesheet">
    <link href="{{ asset('css/history.css') }}" rel="stylesheet">
    <link href="{{ asset('css/edge-nav.css') }}" rel="stylesheet">
</head>
<body>
@include('components.module-nav', ['current' => 'history'])

<div class="container-fluid history-page py-4 px-3 px-lg-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">History</h1>
            <p class="text-secondary mb-2">Month-end TFP and category-level income and expense trends</p>
        </div>
    </div>

    <div class="row g-3 history-layout">
        <div class="col-xl-4">
            <div class="card panel-card history-input-card">
                <div class="card-header">
                    <div class="row">
                        <div class="col-8">
                            <div>Monthly Inputs</div>
                            <label class="d-block mt-1 mb-0 fw-normal">
                                <span class="visually-hidden">Selected month</span>
                                <input id="historyMonth" class="form-control form-control-sm month-input" type="text" value="{{ $latestMonth }}" autocomplete="off">
                            </label>
                        </div>
                        <div class="col-4 d-flex align-items-center justify-content-end">
                            <button id="saveHistoryBtn" class="w-50 btn btn-dark btn-sm" type="button">Save</button>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="projection-input-tabs nav" id="historyInputTabs" role="tablist">
                        <button class="projection-input-tab active" id="history-tab-balances" data-bs-toggle="tab" data-bs-target="#history-pane-balances" type="button" role="tab" aria-controls="history-pane-balances" aria-selected="true" aria-label="Balances" data-bs-title="Balances">
                            <i class="fa-solid fa-wallet" aria-hidden="true"></i>
                        </button>
                        <button class="projection-input-tab" id="history-tab-income" data-bs-toggle="tab" data-bs-target="#history-pane-income" type="button" role="tab" aria-controls="history-pane-income" aria-selected="false" aria-label="Income" data-bs-title="Income">
                            <i class="fa-solid fa-money-bill-trend-up" aria-hidden="true"></i>
                        </button>
                        <button class="projection-input-tab" id="history-tab-expenses" data-bs-toggle="tab" data-bs-target="#history-pane-expenses" type="button" role="tab" aria-controls="history-pane-expenses" aria-selected="false" aria-label="Expenses" data-bs-title="Expenses">
                            <i class="fa-solid fa-basket-shopping" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="history-pane-balances" role="tabpanel" aria-labelledby="history-tab-balances" tabindex="0">
                            <div class="input-subcard">
                                <fieldset>
                                    <legend class="section-subtitle mb-2 fw-semibold">Calculated positions at month end</legend>
                                    <div class="row g-2">
                                        <div class="col-4">
                                            <label for="monthEndTotalInput" class="form-label form-label-sm">TFP</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">RM</span>
                                                <input id="monthEndTotalInput" class="form-control compact-input" type="number" step="0.01" min="0" placeholder="0.00" readonly>
                                            </div>
                                        </div>
                                        <div class="col-4">
                                            <label for="monthEndWbpInput" class="form-label form-label-sm">WBP</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">RM</span>
                                                <input id="monthEndWbpInput" class="form-control compact-input" type="number" placeholder="—" readonly>
                                            </div>
                                        </div>
                                        <div class="col-4">
                                            <label for="monthEndLfpInput" class="form-label form-label-sm">LFP</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">RM</span>
                                                <input id="monthEndLfpInput" class="form-control compact-input" type="number" placeholder="—" readonly>
                                            </div>
                                        </div>
                                    </div>
                                </fieldset>
                            </div>
                            <div class="input-subcard">
                                <fieldset>
                                    <legend class="section-subtitle mb-2 fw-semibold">Recorded balances at month end</legend>
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <label for="closingCohInput" class="form-label form-label-sm">COH</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">RM</span>
                                                <input id="closingCohInput" class="form-control compact-input" type="number" step="0.01" min="0" placeholder="0.00">
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <label for="closingElrInput" class="form-label form-label-sm">ELR</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">RM</span>
                                                <input id="closingElrInput" class="form-control compact-input" type="number" step="0.01" min="0" placeholder="0.00">
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <label for="closingIvpInput" class="form-label form-label-sm">IVP</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">RM</span>
                                                <input id="closingIvpInput" class="form-control compact-input" type="number" step="0.01" min="0">
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <label for="closingEpfInput" class="form-label form-label-sm">EPF</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">RM</span>
                                                <input id="closingEpfInput" class="form-control compact-input" type="number" step="0.01" min="0" placeholder="0.00">
                                            </div>
                                        </div>
                                    </div>
                                </fieldset>
                            </div>
                        </div>

                        <div class="tab-pane fade" id="history-pane-expenses" role="tabpanel" aria-labelledby="history-tab-expenses" tabindex="0">
                            <div class="input-subcard history-category-card">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h2 class="section-subtitle mb-0">Expenses</h2>
                                </div>
                                <div id="expenseInputs" class="history-category-list"></div>
                            </div>
                        </div>

                        <div class="tab-pane fade" id="history-pane-income" role="tabpanel" aria-labelledby="history-tab-income" tabindex="0">
                            <div class="input-subcard history-category-card">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h2 class="section-subtitle mb-0">Income</h2>
                                </div>
                                <div id="incomeInputs" class="history-category-list"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-8">
            <div class="card panel-card history-visualisation-card">
                <div class="card-header">
                    <div class="history-visualisation-header">
                        <div class="history-visualisation-title">
                            <div>Visualisation</div>
                            <div class="small text-secondary fw-normal"><span id="historyVisualisationSubtitleLabel">Latest:</span> <span id="latestMonthDisplay">-</span></div>
                        </div>
                        <div class="history-visualisation-actions">
                            <div id="historyMonthCountControls" class="d-flex align-items-center gap-2">
                                <label for="historyMonthCount" class="small fw-normal mb-0">Months</label>
                                <input id="historyMonthCount" class="form-control form-control-sm" type="number" min="1" max="24" step="1" value="13" required style="width: 4.5rem;">
                            </div>
                            <div id="currentAccrualControls" class="form-check history-current-accrual-toggle d-none">
                                <input id="showCurrentAccrualOverlay" class="form-check-input" type="checkbox">
                                <label class="form-check-label" for="showCurrentAccrualOverlay">Unpaid accrual</label>
                            </div>
                            <div id="expenseWaffleValueControls" class="btn-group btn-group-sm history-waffle-value-toggle d-none" role="group" aria-label="Expense category value display">
                                <input class="btn-check" type="radio" name="expenseWaffleValueMode" id="expenseWaffleModeSen" value="sen" checked>
                                <label class="btn btn-outline-secondary" for="expenseWaffleModeSen">sen/RM</label>
                                <input class="btn-check" type="radio" name="expenseWaffleValueMode" id="expenseWaffleModeRm" value="rm">
                                <label class="btn btn-outline-secondary" for="expenseWaffleModeRm">RM</label>
                            </div>
                            <div id="expenseCategoryTrendControls" class="history-expense-category-trend-controls d-none">
                                <label class="visually-hidden" for="expenseCategoryTrendSelect">Expense category</label>
                                <select id="expenseCategoryTrendSelect" class="form-select form-select-sm" aria-label="Expense category">
                                    @foreach ($expenseCategories as $category)
                                        <option value="{{ $category['id'] }}">{{ $category['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="history-visualisation-switcher">
                                <select id="historyVisualisationSelect" class="form-select form-select-sm history-visualisation-select" aria-label="History visualisation">
                                    <option value="coh" selected>TFP Trend</option>
                                    <option value="coh-breakdown">COH, ELR and EPF</option>
                                    <option value="wealth-position">IVP and WBP Trend</option>
                                    <option value="income-expense">Income and Expenses</option>
                                    <option value="expense-category">Expense Category Grid</option>
                                    <option value="expense-category-trend">Expense Category Trend</option>
                                </select>
                                <div class="history-window-controls" aria-label="History month window controls">
                                    <button id="previousWindowBtn" class="btn btn-outline-secondary btn-sm" type="button" aria-label="Move history window back one month">
                                        <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                                    </button>
                                    <button id="nextWindowBtn" class="btn btn-outline-secondary btn-sm" type="button" aria-label="Move history window forward one month">
                                        <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div id="historyCohPane" class="history-visualisation-pane">
                        <div class="history-chart-wrap">
                            <canvas id="historyCohChart"></canvas>
                        </div>
                    </div>
                    <div id="historyCohBreakdownPane" class="history-visualisation-pane d-none">
                        <div class="history-chart-wrap history-chart-wrap-compact">
                            <canvas id="historyCohBreakdownChart"></canvas>
                        </div>
                    </div>
                    <div id="historyIncomeExpensePane" class="history-visualisation-pane d-none">
                        <div class="history-chart-wrap history-chart-wrap-compact">
                            <canvas id="historyIncomeExpenseChart"></canvas>
                        </div>
                    </div>
                    <div id="historyWealthPositionPane" class="history-visualisation-pane d-none">
                        <div class="history-chart-wrap">
                            <canvas id="historyWealthPositionChart" role="img" aria-label="Month-end IVP and WBP trend"></canvas>
                        </div>
                    </div>
                    <div id="historyExpenseCategoryPane" class="history-visualisation-pane d-none">
                        <div class="history-waffle-chart-wrap">
                            <div id="historyExpenseCategoryChart" class="history-waffle-chart" role="group" aria-label="Expenses by category"></div>
                        </div>
                    </div>
                    <div id="historyExpenseCategoryTrendPane" class="history-visualisation-pane d-none">
                        <div class="history-chart-wrap">
                            <canvas id="historyExpenseCategoryTrendChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="statusMessage" aria-live="polite"></div>

@php
    $expenseCategoriesPayload = $expenseCategories->map(fn ($category) => [
        'id' => (int) $category['id'],
        'name' => $category['name'],
    ])->values();
    $incomeCategoriesPayload = $incomeCategories->map(fn ($category) => [
        'id' => (int) $category['id'],
        'name' => $category['name'],
    ])->values();
@endphp

<script>
    window.historyConfig = {
        latestMonth: @json($latestMonth),
        monthsEndpoint: @json(route('history.months')),
        saveEndpoint: @json(route('history.months.save')),
        counterSnapshotEndpoint: @json(route('counter.snapshot')),
        expenseCategories: @json($expenseCategoriesPayload),
        incomeCategories: @json($incomeCategoriesPayload),
    };
</script>
<script type="module" src="{{ asset('js/edge-nav.js') }}"></script>
<script type="module" src="{{ asset('js/history-page.js') }}"></script>
@livewireScripts
</body>
</html>
