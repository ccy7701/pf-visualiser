(function () {
    const config = window.historyConfig || {};
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const money = new Intl.NumberFormat('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const wholeNumber = new Intl.NumberFormat('en-MY', { maximumFractionDigits: 0 });
    const monthLabelFormatter = new Intl.DateTimeFormat('en-MY', { month: 'short', year: 'numeric' });

    const expenseCategories = config.expenseCategories || [];
    const incomeCategories = config.incomeCategories || [];
    const balanceComponents = {
        WBP: [
            { label: 'IVP', field: 'closing_ivp', color: '#86efac' },
            { label: 'EPF', field: 'closing_epf', color: '#34b399' },
        ],
        LFP: [
            { label: 'COH', field: 'closing_coh', color: '#93c5fd' },
            { label: 'ELR', field: 'closing_elr', color: '#5fa1f3' },
        ],
    };

    let cohChart = null;
    let cohBreakdownChart = null;
    let incomeExpenseChart = null;
    let expenseCategoryTrendChart = null;
    let months = [];
    let monthCount = 13;
    let selectedMonth = config.latestMonth || '';
    let activeHistoryVisualisation = 'coh';
    let counterSnapshot = null;
    let showCurrentAccrualOverlay = false;
    const deselectedExpenseWaffleCategoryIds = new Set();
    let expenseWaffleValueMode = 'sen';
    let statusTimer = null;
    const categoryPalette = [
        '#0d6efd',
        '#198754',
        '#dc3545',
        '#fd7e14',
        '#6f42c1',
        '#20c997',
        '#d63384',
        '#ffc107',
        '#0dcaf0',
        '#6c757d',
        '#6610f2',
        '#2b8a3e',
    ];

    function toNumber(value, fallback = 0) {
        const parsed = Number(value);
        return Number.isFinite(parsed) ? parsed : fallback;
    }

    function formatMonthLabel(month) {
        if (!month || month.length < 7) return month || '';
        const d = new Date(`${month}-01T00:00:00`);
        return Number.isNaN(d.getTime()) ? month : monthLabelFormatter.format(d);
    }

    function toMonthOrNull(value) {
        if (!value) return null;

        const raw = String(value).trim();
        const match = raw.match(/^(\d{4})-(\d{2})/);
        if (!match) return null;

        const month = Number(match[2]);
        return month >= 1 && month <= 12 ? `${match[1]}-${match[2]}` : null;
    }

    function shiftMonth(month, delta) {
        if (!month || month.length < 7) return month;

        const d = new Date(`${month}-01T00:00:00`);
        if (Number.isNaN(d.getTime())) return month;

        d.setMonth(d.getMonth() + delta);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    }

    function setStatus(message, isError = false) {
        const el = document.getElementById('statusMessage');
        if (!el) return;

        el.textContent = message;
        el.classList.toggle('is-error', isError);
        el.classList.add('is-visible');

        if (statusTimer) clearTimeout(statusTimer);
        statusTimer = setTimeout(() => {
            el.classList.remove('is-visible');
        }, 3000);
    }

    function normalizeBreakdown(items, categories) {
        const amountByCategory = new Map();

        (Array.isArray(items) ? items : []).forEach((item) => {
            amountByCategory.set(Number(item.category_id), toNumber(item.amount, 0));
        });

        return categories.map((category) => ({
            category_id: Number(category.id),
            name: category.name,
            amount: amountByCategory.get(Number(category.id)) || 0,
        }));
    }

    function findMonth(month) {
        return months.find((row) => row.month === month) || null;
    }

    function total(items) {
        return (items || []).reduce((carry, item) => carry + toNumber(item.amount, 0), 0);
    }

    function balanceTotalFromValues(closingCoh, closingElr, closingIvp, closingEpf) {
        return toNumber(closingCoh, 0) + toNumber(closingElr, 0) + toNumber(closingIvp, 0) + toNumber(closingEpf, 0);
    }

    function lfpFromValues(closingCoh, closingElr) {
        if (closingCoh == null || closingCoh === '' || closingElr == null || closingElr === '') {
            return null;
        }

        return Number(closingCoh) + Number(closingElr);
    }

    function balanceTotalForRow(row) {
        if (!row) return 0;

        return balanceTotalFromValues(row.closing_coh, row.closing_elr, row.closing_ivp, row.closing_epf);
    }

    function currentMonthKey() {
        const now = new Date();
        return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
    }

    function latestKnownRetirementBalances(beforeMonth) {
        const currentIndex = months.findIndex((row) => row.month === beforeMonth);
        const searchRows = currentIndex >= 0 ? months.slice(0, currentIndex + 1) : months;

        for (let index = searchRows.length - 1; index >= 0; index--) {
            const row = searchRows[index];
            if (row && (row.closing_elr !== null || row.closing_epf !== null)) {
                return {
                    elr: toNumber(row.closing_elr, 0),
                    epf: toNumber(row.closing_epf, 0),
                };
            }
        }

        return { elr: 0, epf: 0 };
    }

    function currentAccruedBalanceForRow(row) {
        if (!showCurrentAccrualOverlay || !counterSnapshot || row?.month !== currentMonthKey()) {
            return null;
        }

        const retirementBalances = latestKnownRetirementBalances(row.month);
        const currentTotal = row.has_record
            ? balanceTotalForRow(row)
            : balanceTotalFromValues(counterSnapshot.actual_counter, retirementBalances.elr, 0, retirementBalances.epf);

        return currentTotal + toNumber(counterSnapshot.accrued_salary, 0);
    }

    function currentBalanceOverlayDatasets() {
        if (!showCurrentAccrualOverlay || !counterSnapshot) return [];

        const currentMonth = currentMonthKey();
        const currentIndex = months.findIndex((row) => row.month === currentMonth);
        if (currentIndex < 0) return [];

        const currentRow = months[currentIndex];
        const accruedCurrentTotal = currentAccruedBalanceForRow(currentRow);

        const accruedData = months.map(() => null);
        if (currentIndex > 0) {
            accruedData[currentIndex - 1] = balanceTotalForRow(months[currentIndex - 1]);
        }
        accruedData[currentIndex] = accruedCurrentTotal;

        return [
            {
                label: 'Total Balance + Accrual',
                data: accruedData,
                borderColor: 'rgba(25, 135, 84, 0.42)',
                backgroundColor: 'rgba(25, 135, 84, 0.08)',
                borderWidth: 2,
                borderDash: [5, 4],
                pointRadius: 4,
                pointHoverRadius: 6,
                tension: 0,
                spanGaps: true,
            },
        ];
    }

    function percentOfTotal(value, totalValue) {
        return totalValue > 0 ? (toNumber(value, 0) / totalValue) * 100 : 0;
    }

    function formatSenPerRinggit(value, totalValue) {
        const percentage = percentOfTotal(value, totalValue);
        return `${Math.round(percentage)} sen/RM`;
    }

    function formatExpenseWaffleValue(value, totalValue) {
        if (expenseWaffleValueMode === 'rm') {
            return `RM ${money.format(value)}`;
        }

        return formatSenPerRinggit(value, totalValue);
    }

    function allocateExpenseWaffleCells(breakdown, totalExpenses) {
        const allocations = breakdown.map((item, index) => {
            const exactCells = percentOfTotal(item.amount, totalExpenses);
            const cellCount = Math.floor(exactCells);

            return {
                ...item,
                index,
                cellCount,
                remainder: exactCells - cellCount,
            };
        });
        let remainingCells = 100 - allocations.reduce((sum, item) => sum + item.cellCount, 0);

        [...allocations]
            .sort((a, b) => b.remainder - a.remainder || a.index - b.index)
            .slice(0, remainingCells)
            .forEach((item) => {
                allocations[item.index].cellCount += 1;
            });

        return allocations;
    }

    function updateExpenseWaffleSelectionState(chart) {
        if (!chart) return;

        chart.querySelectorAll('[data-expense-category-id]').forEach((element) => {
            const categoryId = Number(element.dataset.expenseCategoryId);
            const isSelected = !deselectedExpenseWaffleCategoryIds.has(categoryId);
            element.classList.toggle('is-deselected', !isSelected);
            if (element.matches('.history-waffle-legend-item')) {
                element.setAttribute('aria-pressed', String(isSelected));
            }
        });
    }

    function toggleExpenseWaffleCategory(chart, categoryId) {
        if (deselectedExpenseWaffleCategoryIds.has(categoryId)) {
            deselectedExpenseWaffleCategoryIds.delete(categoryId);
        } else {
            deselectedExpenseWaffleCategoryIds.add(categoryId);
        }

        updateExpenseWaffleSelectionState(chart);
    }

    function renderCategoryInputs(containerId, categories, breakdown, inputClass) {
        const container = document.getElementById(containerId);
        if (!container) return;

        const amountByCategory = new Map();
        normalizeBreakdown(breakdown, categories).forEach((item) => {
            amountByCategory.set(Number(item.category_id), item.amount);
        });

        container.innerHTML = '';
        categories.forEach((category) => {
            const id = `${containerId}-${category.id}`;
            const cell = document.createElement('div');
            cell.className = 'history-category-cell';

            const label = document.createElement('label');
            label.setAttribute('for', id);
            label.textContent = category.name;

            const group = document.createElement('div');
            group.className = 'input-group input-group-sm';

            const prefix = document.createElement('span');
            prefix.className = 'input-group-text';
            prefix.textContent = 'RM';

            const input = document.createElement('input');
            input.id = id;
            input.className = `form-control compact-input ${inputClass}`;
            input.type = 'number';
            input.min = '0';
            input.step = '0.01';
            input.dataset.categoryId = String(category.id);
            input.dataset.categoryName = category.name;
            input.value = String(amountByCategory.get(Number(category.id)) || 0);

            input.addEventListener('input', () => {
                updateTotals();
                if (inputClass === 'history-expense-input') {
                    if (activeHistoryVisualisation === 'expense-category') {
                        renderExpenseCategoryChart();
                    } else if (activeHistoryVisualisation === 'expense-category-trend') {
                        renderExpenseCategoryTrendChart();
                    }
                }
            });

            group.appendChild(prefix);
            group.appendChild(input);
            cell.appendChild(label);
            cell.appendChild(group);
            container.appendChild(cell);
        });

        const totalRow = document.createElement('div');
        totalRow.className = `history-category-row history-category-total-row ${inputClass}-total`;
        totalRow.innerHTML = `
            <div class="history-category-total-label">Total</div>
            <div class="history-category-total-value">RM <span class="${inputClass}-total-value">0.00</span></div>
        `;
        container.appendChild(totalRow);
    }

    function collectBreakdown(inputClass) {
        return Array.from(document.querySelectorAll(`.${inputClass}`)).map((input) => ({
            category_id: Number(input.dataset.categoryId),
            name: input.dataset.categoryName || '',
            amount: Math.max(0, toNumber(input.value, 0)),
        }));
    }

    function updateTotals() {
        const expenseTotal = total(collectBreakdown('history-expense-input'));
        const incomeTotal = total(collectBreakdown('history-income-input'));

        const expenseEls = document.querySelectorAll('.history-expense-input-total-value');
        const incomeEls = document.querySelectorAll('.history-income-input-total-value');

        expenseEls.forEach((el) => {
            el.textContent = money.format(expenseTotal);
        });
        incomeEls.forEach((el) => {
            el.textContent = money.format(incomeTotal);
        });
    }

    function updateMonthEndTotals() {
        const totalInput = document.getElementById('monthEndTotalInput');
        const wbpInput = document.getElementById('monthEndWbpInput');
        const lfpInput = document.getElementById('monthEndLfpInput');
        const closingCoh = document.getElementById('closingCohInput')?.value;
        const closingElr = document.getElementById('closingElrInput')?.value;
        const closingEpf = document.getElementById('closingEpfInput')?.value;
        const closingIvp = document.getElementById('closingIvpInput')?.value;

        if (totalInput) totalInput.value = balanceTotalFromValues(closingCoh, closingElr, closingIvp, closingEpf).toFixed(2);
        if (wbpInput) {
            wbpInput.value = closingIvp && closingEpf
                ? (Number(closingIvp) + Number(closingEpf)).toFixed(2)
                : '';
        }
        if (lfpInput) {
            lfpInput.value = lfpFromValues(closingCoh, closingElr)?.toFixed(2) ?? '';
        }
    }

    function renderInputs() {
        const row = findMonth(selectedMonth);
        const monthInput = document.getElementById('historyMonth');
        const closingCohInput = document.getElementById('closingCohInput');
        const closingElrInput = document.getElementById('closingElrInput');
        const closingEpfInput = document.getElementById('closingEpfInput');
        const closingIvpInput = document.getElementById('closingIvpInput');

        if (monthInput) monthInput.value = selectedMonth;
        if (closingCohInput) closingCohInput.value = row?.closing_coh ?? '';
        if (closingElrInput) closingElrInput.value = row?.closing_elr ?? '';
        if (closingEpfInput) closingEpfInput.value = row?.closing_epf ?? '';
        if (closingIvpInput) closingIvpInput.value = row?.closing_ivp ?? '';

        updateMonthEndTotals();
        renderCategoryInputs('expenseInputs', expenseCategories, row?.expense_breakdown || [], 'history-expense-input');
        renderCategoryInputs('incomeInputs', incomeCategories, row?.income_breakdown || [], 'history-income-input');
        updateTotals();
    }

    function baseChartOptions() {
        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            scales: {
                x: {
                    grid: {
                        display: false,
                    },
                },
                y: {
                    ticks: {
                        callback: (value) => `RM ${money.format(value)}`,
                    },
                },
            },
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    callbacks: {
                        label: (context) => `${context.dataset.label}: RM ${money.format(context.parsed.y)}`,
                    },
                },
            },
        };
    }

    function applySharedXAxisOptions(options, bottomPadding = 58) {
        options.scales.x.offset = true;
        options.scales.x.ticks = {
            display: false,
        };
        options.layout = {
            padding: {
                bottom: bottomPadding,
            },
        };

        return options;
    }

    function formatAxisMonth(month) {
        return months.length >= 15
            ? `${month.slice(5, 7)}/${month.slice(2, 4)}`
            : formatMonthLabel(month);
    }

    function formatAxisValue(value) {
        return (months.length >= 15 ? wholeNumber : money).format(value);
    }

    function createHistoryAxisLabelPlugin(id, linesForRow) {
        return {
            id,
            afterDraw(chart) {
                const { ctx, chartArea, scales } = chart;
                const xScale = scales.x;

                if (!xScale) {
                    return;
                }

                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'top';

                xScale.ticks.forEach((_tick, index) => {
                    const rowIndex = xScale.ticks[index].value;
                    const row = months[rowIndex];
                    if (!row) {
                        return;
                    }

                    const x = xScale.getPixelForTick(index);
                    const y = chartArea.bottom + 12;
                    const lines = linesForRow(row);

                    lines.forEach((line, lineIndex) => {
                        ctx.fillStyle = line.color;
                        ctx.font = line.font || '11px system-ui, sans-serif';
                        ctx.fillText(line.text, x, y + (lineIndex * 16));
                    });
                });

                ctx.restore();
            },
        };
    }

    function renderCohChart() {
        const canvas = document.getElementById('historyCohChart');
        if (!canvas || typeof Chart === 'undefined') return;

        if (cohChart) {
            cohChart.destroy();
        }

        const options = applySharedXAxisOptions(baseChartOptions(), showCurrentAccrualOverlay && counterSnapshot ? 60 : 44);
        options.plugins.tooltip.callbacks.label = (context) => `${context.dataset.label}: RM ${money.format(context.parsed.y)}`;

        cohChart = new Chart(canvas, {
            type: 'line',
            data: {
                labels: months.map((row) => formatMonthLabel(row.month)),
                datasets: [
                    {
                        label: 'Total Balance',
                        data: months.map((row) => balanceTotalForRow(row)),
                        borderColor: '#0d6efd',
                        backgroundColor: 'rgba(13, 110, 253, 0.12)',
                        borderWidth: 3,
                        pointRadius: 4,
                        tension: 0,
                        yAxisID: 'y',
                        spanGaps: true,
                    },
                    ...currentBalanceOverlayDatasets(),
                ],
            },
            options,
            plugins: [
                createHistoryAxisLabelPlugin('historyCohLabels', (row) => {
                    const lines = [
                        { text: formatAxisMonth(row.month), color: '#212529' },
                        { text: formatAxisValue(balanceTotalForRow(row)), color: '#0d6efd' },
                    ];
                    const accruedBalance = currentAccruedBalanceForRow(row);

                    if (accruedBalance !== null) {
                        lines.push({ text: formatAxisValue(accruedBalance), color: '#198754' });
                    }

                    return lines;
                }),
            ],
        });
    }

    const balanceBreakdownHover = {
        id: 'historyBalanceBreakdownHover',
        afterDatasetsDraw(chart) {
            const active = chart.getActiveElements()[0];
            if (!active) return;

            const row = months[active.index];
            const components = balanceComponents[chart.data.datasets[active.datasetIndex].label];
            const amounts = components.map(({ field }) => row[field]);
            const [first, second] = amounts;
            const total = first + second;

            // Opposite signs offset each other and cannot be drawn as portions of the net segment.
            if (first == null || second == null || total === 0 || first * second < 0) return;

            const { ctx } = chart;
            const { x, y, base, width } = active.element.getProps(['x', 'y', 'base', 'width']);
            const boundary = base + (y - base) * (first / total);
            const edges = [base, boundary, y];

            ctx.save();
            ctx.font = '600 10px system-ui, sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';

            components.forEach(({ label, color }, index) => {
                const top = Math.min(edges[index], edges[index + 1]);
                const height = Math.abs(edges[index + 1] - edges[index]);
                if (height === 0) return;

                ctx.fillStyle = color;
                ctx.fillRect(x - width / 2, top, width, height);

                if (height >= 14 && width >= ctx.measureText(label).width + 4) {
                    ctx.fillStyle = '#102a43';
                    ctx.fillText(label, x, top + height / 2);
                }
            });

            ctx.restore();
        },
    };

    function renderCohBreakdownChart() {
        const canvas = document.getElementById('historyCohBreakdownChart');
        if (!canvas || typeof Chart === 'undefined') return;

        if (cohBreakdownChart) {
            cohBreakdownChart.destroy();
        }

        const options = applySharedXAxisOptions(baseChartOptions(), 44);
        options.scales.x.stacked = true;
        options.scales.y.stacked = true;
        options.datasets = { bar: { borderWidth: 1, categoryPercentage: 0.72, barPercentage: 0.78 } };
        options.interaction = { mode: 'nearest', intersect: true };
        options.plugins.legend.display = true;
        options.plugins.legend.position = 'top';
        options.plugins.tooltip.callbacks.afterLabel = ({ dataset, dataIndex }) => {
            const row = months[dataIndex];

            return balanceComponents[dataset.label].map(({ label, field }) => `${label}: RM ${money.format(row[field])}`);
        };

        cohBreakdownChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: months.map((row) => formatMonthLabel(row.month)),
                datasets: [
                    {
                        label: 'WBP',
                        data: months.map((row) => row.closing_wbp),
                        backgroundColor: 'rgba(25, 135, 84, 0.72)',
                        borderColor: '#198754',
                    },
                    {
                        label: 'LFP',
                        data: months.map((row) => lfpFromValues(row.closing_coh, row.closing_elr)),
                        backgroundColor: 'rgba(13, 110, 253, 0.76)',
                        borderColor: '#0d6efd',
                    },
                ],
            },
            options,
            plugins: [
                balanceBreakdownHover,
                createHistoryAxisLabelPlugin('historyCohBreakdownLabels', (row) => [
                    { text: formatAxisMonth(row.month), color: '#212529' },
                ]),
            ],
        });
    }

    function renderIncomeExpenseChart() {
        const canvas = document.getElementById('historyIncomeExpenseChart');
        if (!canvas || typeof Chart === 'undefined') return;

        if (incomeExpenseChart) {
            incomeExpenseChart.destroy();
        }

        const options = applySharedXAxisOptions(baseChartOptions(), 58);

        incomeExpenseChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: months.map((row) => formatMonthLabel(row.month)),
                datasets: [
                    {
                        label: 'Income',
                        data: months.map((row) => row.total_income),
                        backgroundColor: 'rgba(25, 135, 84, 0.72)',
                        borderColor: '#198754',
                        borderWidth: 1,
                        categoryPercentage: 0.72,
                        barPercentage: 0.78,
                        yAxisID: 'y',
                    },
                    {
                        label: 'Expenses',
                        data: months.map((row) => row.total_expenses),
                        backgroundColor: 'rgba(220, 53, 69, 0.72)',
                        borderColor: '#dc3545',
                        borderWidth: 1,
                        categoryPercentage: 0.72,
                        barPercentage: 0.78,
                        yAxisID: 'y',
                    },
                ],
            },
            options,
            plugins: [
                createHistoryAxisLabelPlugin('historyIncomeExpenseLabels', (row) => [
                    { text: formatAxisMonth(row.month), color: '#212529' },
                    { text: formatAxisValue(toNumber(row.total_income, 0)), color: '#198754' },
                    { text: formatAxisValue(toNumber(row.total_expenses, 0)), color: '#dc3545' },
                ]),
            ],
        });
    }

    function renderExpenseCategoryChart() {
        const chart = document.getElementById('historyExpenseCategoryChart');
        if (!chart) return;

        const row = findMonth(selectedMonth);
        const currentInputMonth = document.getElementById('historyMonth')?.value || selectedMonth;
        const hasRenderedExpenseInputs = document.querySelectorAll('.history-expense-input').length > 0;
        const sourceBreakdown = currentInputMonth === selectedMonth && hasRenderedExpenseInputs
            ? collectBreakdown('history-expense-input')
            : row?.expense_breakdown || [];
        const breakdown = normalizeBreakdown(sourceBreakdown, expenseCategories)
            .filter((item) => toNumber(item.amount, 0) > 0)
            .sort((a, b) => toNumber(b.amount, 0) - toNumber(a.amount, 0));
        const totalExpenses = total(breakdown);
        chart.replaceChildren();

        if (totalExpenses <= 0) {
            const emptyState = document.createElement('div');
            emptyState.className = 'history-waffle-empty';
            emptyState.textContent = 'No expense data for this month.';
            chart.appendChild(emptyState);
            chart.setAttribute('aria-label', 'Expenses by category: no expense data for this month');
            return;
        }

        const allocations = allocateExpenseWaffleCells(breakdown, totalExpenses);
        const grid = document.createElement('div');
        const legend = document.createElement('div');
        grid.className = 'history-waffle-grid';
        grid.setAttribute('aria-hidden', 'true');
        legend.className = 'history-waffle-legend';

        let cellIndex = 0;
        allocations.forEach((item) => {
            const categoryId = Number(item.category_id);
            const color = categoryPalette[item.index % categoryPalette.length];
            const formattedValue = formatExpenseWaffleValue(item.amount, totalExpenses);

            for (let index = 0; index < item.cellCount; index += 1) {
                const cell = document.createElement('span');
                cell.className = 'history-waffle-cell';
                cell.dataset.expenseCategoryId = String(categoryId);
                cell.style.backgroundColor = color;
                cell.style.gridColumn = String((cellIndex % 10) + 1);
                cell.style.gridRow = String(Math.floor(cellIndex / 10) + 1);
                cell.title = `${item.name}: ${formattedValue}`;
                cell.addEventListener('click', () => {
                    toggleExpenseWaffleCategory(chart, categoryId);
                });
                cellIndex += 1;
                grid.appendChild(cell);
            }

            const legendItem = document.createElement('button');
            const swatch = document.createElement('span');
            const name = document.createElement('span');
            const value = document.createElement('span');
            legendItem.type = 'button';
            legendItem.className = 'history-waffle-legend-item';
            legendItem.dataset.expenseCategoryId = String(categoryId);
            legendItem.setAttribute('aria-label', `${item.name}: ${formattedValue}, ${item.cellCount} of 100 squares`);
            swatch.className = 'history-waffle-swatch';
            swatch.style.backgroundColor = color;
            name.className = 'history-waffle-legend-name';
            name.textContent = item.name;
            value.className = 'history-waffle-legend-value';
            value.textContent = formattedValue;
            legendItem.append(swatch, name, value);
            legendItem.addEventListener('click', () => {
                toggleExpenseWaffleCategory(chart, categoryId);
            });
            legend.appendChild(legendItem);
        });

        chart.setAttribute('aria-label', `Expenses by category. ${allocations.map((item) => `${item.name}: ${item.cellCount} of 100 squares`).join(', ')}`);
        chart.append(grid, legend);
        updateExpenseWaffleSelectionState(chart);
    }

    function expenseCategoryAmountForRow(row, categoryId) {
        if (!row) return 0;

        const useCurrentInputs = row.month === selectedMonth
            && document.getElementById('historyMonth')?.value === selectedMonth
            && document.querySelectorAll('.history-expense-input').length > 0;
        const breakdown = useCurrentInputs
            ? collectBreakdown('history-expense-input')
            : row.expense_breakdown || [];
        const category = breakdown.find((item) => Number(item.category_id) === categoryId);

        return toNumber(category?.amount, 0);
    }

    function renderExpenseCategoryTrendChart() {
        const canvas = document.getElementById('historyExpenseCategoryTrendChart');
        const categorySelect = document.getElementById('expenseCategoryTrendSelect');
        if (!canvas || !categorySelect || typeof Chart === 'undefined') return;

        if (expenseCategoryTrendChart) {
            expenseCategoryTrendChart.destroy();
        }

        const categoryId = Number(categorySelect.value);
        const categoryName = expenseCategories.find((category) => Number(category.id) === categoryId)?.name || 'Expense';
        const options = applySharedXAxisOptions(baseChartOptions(), 44);

        expenseCategoryTrendChart = new Chart(canvas, {
            type: 'line',
            data: {
                labels: months.map((row) => formatMonthLabel(row.month)),
                datasets: [
                    {
                        label: categoryName,
                        data: months.map((row) => expenseCategoryAmountForRow(row, categoryId)),
                        borderColor: '#dc3545',
                        backgroundColor: 'rgba(220, 53, 69, 0.12)',
                        borderWidth: 3,
                        pointRadius: 4,
                        tension: 0,
                        yAxisID: 'y',
                    },
                ],
            },
            options,
            plugins: [
                createHistoryAxisLabelPlugin('historyExpenseCategoryTrendLabels', (row) => [
                    { text: formatAxisMonth(row.month), color: '#212529' },
                    { text: formatAxisValue(expenseCategoryAmountForRow(row, categoryId)), color: '#dc3545' },
                ]),
            ],
        });
    }

    function setActiveVisualisation(value) {
        activeHistoryVisualisation = ['coh', 'coh-breakdown', 'income-expense', 'expense-category', 'expense-category-trend'].includes(value) ? value : 'coh';

        const subtitleLabel = document.getElementById('historyVisualisationSubtitleLabel');
        if (subtitleLabel) {
            subtitleLabel.textContent = activeHistoryVisualisation === 'expense-category' ? 'Showing:' : 'Latest:';
        }

        document.getElementById('historyCohPane')?.classList.toggle('d-none', activeHistoryVisualisation !== 'coh');
        document.getElementById('historyCohBreakdownPane')?.classList.toggle('d-none', activeHistoryVisualisation !== 'coh-breakdown');
        document.getElementById('historyIncomeExpensePane')?.classList.toggle('d-none', activeHistoryVisualisation !== 'income-expense');
        document.getElementById('historyExpenseCategoryPane')?.classList.toggle('d-none', activeHistoryVisualisation !== 'expense-category');
        document.getElementById('historyExpenseCategoryTrendPane')?.classList.toggle('d-none', activeHistoryVisualisation !== 'expense-category-trend');
        document.getElementById('currentAccrualControls')?.classList.toggle('d-none', activeHistoryVisualisation !== 'coh');
        document.getElementById('expenseWaffleValueControls')?.classList.toggle('d-none', activeHistoryVisualisation !== 'expense-category');
        document.getElementById('expenseCategoryTrendControls')?.classList.toggle('d-none', activeHistoryVisualisation !== 'expense-category-trend');
        document.getElementById('historyMonthCountControls')?.classList.toggle('d-none', activeHistoryVisualisation === 'expense-category');
    }

    function renderActiveVisualisation() {
        setActiveVisualisation(activeHistoryVisualisation);

        if (activeHistoryVisualisation === 'coh') {
            renderCohChart();
        } else if (activeHistoryVisualisation === 'coh-breakdown') {
            renderCohBreakdownChart();
        } else if (activeHistoryVisualisation === 'income-expense') {
            renderIncomeExpenseChart();
        } else if (activeHistoryVisualisation === 'expense-category') {
            renderExpenseCategoryChart();
        } else {
            renderExpenseCategoryTrendChart();
        }
    }

    function renderAll() {
        const latestDisplay = document.getElementById('latestMonthDisplay');
        if (latestDisplay && months.length) {
            latestDisplay.textContent = formatMonthLabel(months[months.length - 1].month);
        }

        renderInputs();
        renderActiveVisualisation();
    }

    async function loadMonths(latestMonth) {
        const url = new URL(config.monthsEndpoint, window.location.origin);
        url.searchParams.set('latest_month', latestMonth);
        url.searchParams.set('month_count', monthCount);

        const response = await fetch(url.toString());
        if (!response.ok) {
            throw new Error('Unable to load history months.');
        }

        const payload = await response.json();
        months = payload.months || [];
        selectedMonth = latestMonth;
        const monthInput = document.getElementById('historyMonth');
        if (monthInput?._flatpickr) {
            monthInput._flatpickr.setDate(`${latestMonth}-01`, false);
        } else if (monthInput) {
            monthInput.value = latestMonth;
        }
        renderAll();
    }

    async function loadCounterSnapshot() {
        if (!config.counterSnapshotEndpoint) return;

        const response = await fetch(config.counterSnapshotEndpoint);
        if (!response.ok) {
            throw new Error('Unable to load current Counter snapshot.');
        }

        counterSnapshot = await response.json();
        if (activeHistoryVisualisation === 'coh' && showCurrentAccrualOverlay) {
            renderCohChart();
        }
    }

    async function saveMonth() {
        const monthInput = document.getElementById('historyMonth');
        const closingCohInput = document.getElementById('closingCohInput');
        const closingElrInput = document.getElementById('closingElrInput');
        const closingEpfInput = document.getElementById('closingEpfInput');
        const month = monthInput?.value || selectedMonth;
        const closingCoh = closingCohInput?.value;
        const closingElr = closingElrInput?.value;
        const closingEpf = closingEpfInput?.value;
        const closingIvp = document.getElementById('closingIvpInput')?.value;

        if (!month) {
            setStatus('Select a month first.', true);
            return;
        }

        if (String(closingCoh || '').trim() === '') {
            setStatus('Enter COH at month end before saving.', true);
            return;
        }

        const response = await fetch(config.saveEndpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                month,
                closing_coh: Number(closingCoh),
                closing_elr: String(closingElr || '').trim() === '' ? null : Number(closingElr),
                closing_epf: String(closingEpf || '').trim() === '' ? null : Number(closingEpf),
                closing_ivp: closingIvp ? Number(closingIvp) : null,
                expense_breakdown: collectBreakdown('history-expense-input'),
                income_breakdown: collectBreakdown('history-income-input'),
            }),
        });

        if (!response.ok) {
            setStatus('Unable to save history month.', true);
            return;
        }

        const payload = await response.json();
        const index = months.findIndex((row) => row.month === payload.month?.month);
        if (index >= 0) {
            months[index] = payload.month;
        }

        selectedMonth = payload.month?.month || month;
        setStatus(payload.message || 'History month saved.');
        renderAll();
    }

    function initTabs() {
        document.querySelectorAll('#historyInputTabs [data-bs-toggle="tab"]').forEach((tabButton) => {
            tabButton.addEventListener('shown.bs.tab', () => {
                document.querySelectorAll('#historyInputTabs .projection-input-tab').forEach((btn) => {
                    btn.classList.toggle('active', btn === tabButton);
                });
            });
        });
    }

    function initMonthPicker() {
        const input = document.getElementById('historyMonth');
        if (!input || typeof flatpickr === 'undefined' || typeof monthSelectPlugin === 'undefined') return;

        if (input._flatpickr) {
            input._flatpickr.destroy();
        }

        flatpickr(input, {
            plugins: [new monthSelectPlugin({ shorthand: true, dateFormat: 'Y-m', altFormat: 'M Y' })],
            altInput: true,
            altFormat: 'M Y',
            dateFormat: 'Y-m',
            allowInput: false,
            defaultDate: toMonthOrNull(input.value) ? `${toMonthOrNull(input.value)}-01` : null,
            onChange: (_selectedDates, dateStr) => {
                input.value = toMonthOrNull(dateStr) || '';
                input.dispatchEvent(new Event('change', { bubbles: true }));
            },
        });
    }

    function initBalanceTotalInputs() {
        ['closingCohInput', 'closingElrInput', 'closingEpfInput', 'closingIvpInput'].forEach((id) => {
            document.getElementById(id)?.addEventListener('input', updateMonthEndTotals);
        });

        updateMonthEndTotals();
    }

    function initCurrentAccrualOverlayToggle() {
        const input = document.getElementById('showCurrentAccrualOverlay');
        if (!input) return;

        showCurrentAccrualOverlay = input.checked;
        input.addEventListener('change', (event) => {
            showCurrentAccrualOverlay = Boolean(event.target.checked);
            if (showCurrentAccrualOverlay && !counterSnapshot) {
                loadCounterSnapshot().catch((error) => setStatus(error.message, true));
            }
            renderCohChart();
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initTabs();
        initMonthPicker();
        initBalanceTotalInputs();
        initCurrentAccrualOverlayToggle();

        document.getElementById('historyMonthCount')?.addEventListener('change', (event) => {
            const input = event.target;
            if (!input.checkValidity()) {
                input.reportValidity();
                return;
            }
            monthCount = Number(input.value);
            loadMonths(months[months.length - 1]?.month || selectedMonth)
                .catch((error) => setStatus(error.message, true));
        });

        document.getElementById('previousWindowBtn')?.addEventListener('click', () => {
            const latestMonth = shiftMonth(months[months.length - 1]?.month || selectedMonth, -1);
            loadMonths(latestMonth).catch((error) => setStatus(error.message, true));
        });

        document.getElementById('nextWindowBtn')?.addEventListener('click', () => {
            const latestMonth = shiftMonth(months[months.length - 1]?.month || selectedMonth, 1);
            loadMonths(latestMonth).catch((error) => setStatus(error.message, true));
        });

        document.getElementById('historyMonth')?.addEventListener('change', (event) => {
            const nextMonth = event.target.value;
            if (!nextMonth) return;
            loadMonths(nextMonth).catch((error) => setStatus(error.message, true));
        });

        document.getElementById('historyVisualisationSelect')?.addEventListener('change', (event) => {
            setActiveVisualisation(event.target.value);
            renderActiveVisualisation();
        });

        document.getElementById('expenseCategoryTrendSelect')?.addEventListener('change', () => {
            if (activeHistoryVisualisation === 'expense-category-trend') {
                renderExpenseCategoryTrendChart();
            }
        });

        document.getElementById('saveHistoryBtn')?.addEventListener('click', () => {
            saveMonth().catch((error) => setStatus(error.message, true));
        });

        document.querySelectorAll('input[name="expenseWaffleValueMode"]').forEach((input) => {
            input.addEventListener('change', (event) => {
                expenseWaffleValueMode = event.target.value === 'rm' ? 'rm' : 'sen';
                if (activeHistoryVisualisation === 'expense-category') {
                    renderExpenseCategoryChart();
                }
            });
        });

        setActiveVisualisation(activeHistoryVisualisation);
        loadMonths(selectedMonth).catch((error) => setStatus(error.message, true));
    });
})();
