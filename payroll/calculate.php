<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role([
    'platform_admin',
    'company_admin',
    'hr_manager',
    'payroll_manager'
]);

require_permission('payroll.calculate');

$user = current_user();
$companyId = (int) ($user['company_id'] ?? 0);
$runId = (int) ($_POST['run_id'] ?? 0);

$runUrl = app_url('payroll/run.php?id=' . $runId);

if ($companyId <= 0 || $runId <= 0) {
    set_flash('error', 'Invalid payroll run.');
    header('Location: ' . app_url('payroll/index.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $runUrl);
    exit;
}

verify_csrf();

/**
 * Round payroll amounts to two decimal places.
 */
function payroll_round(float $amount): float
{
    return round($amount, 2);
}

/**
 * Calculate monthly salary using calendar days.
 */
function payroll_monthly_proration(
    float $monthlyAmount,
    string $startDate,
    string $endDate
): float {
    $total = 0.0;

    $cursor = new DateTimeImmutable($startDate);
    $end = new DateTimeImmutable($endDate);

    while ($cursor <= $end) {

        $monthEnd = $cursor->modify('last day of this month');

        $segmentEnd = $monthEnd < $end
            ? $monthEnd
            : $end;

        $days = (int) $cursor->diff($segmentEnd)->days + 1;
        $daysInMonth = (int) $cursor->format('t');

        $total += $monthlyAmount * ($days / $daysInMonth);

        $cursor = $segmentEnd->modify('+1 day');
    }

    return payroll_round($total);
}

/**
 * Calculate progressive PAYE.
 */
function payroll_progressive_tax(
    float $taxablePay,
    array $bands
): float {
    $tax = 0.0;

    foreach ($bands as $band) {

        $lower = (float) $band['income_from'];

        $upper = $band['income_to'] !== null
            ? (float) $band['income_to']
            : INF;

        $rate = (float) $band['calculation_rate'] / 100;

        $amountInBand = max(
            0,
            min($taxablePay, $upper) - $lower
        );

        if ($amountInBand > 0) {
            $tax += $amountInBand * $rate;
        }
    }

    return payroll_round($tax);
}

/**
 * Save an individual payroll component.
 */
function payroll_insert_component(
    PDO $pdo,
    int $companyId,
    int $itemId,
    array $component
): void {

    $stmt = $pdo->prepare("
        INSERT INTO payroll_item_components (
            company_id,
            payroll_item_id,
            component_code,
            component_name,
            component_type,
            calculation_type,
            calculation_rate,
            calculation_base,
            amount,
            is_taxable,
            is_statutory,
            description
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $companyId,
        $itemId,
        $component['code'],
        $component['name'],
        $component['type'],
        $component['calculation_type'] ?? 'fixed',
        $component['rate'] ?? null,
        $component['base'] ?? null,
        payroll_round((float) $component['amount']),
        (int) ($component['taxable'] ?? 0),
        (int) ($component['statutory'] ?? 0),
        $component['description'] ?? null
    ]);
}

try {

    $pdo->beginTransaction();

    /*
     * 1. Load and lock payroll run.
     */

    $stmt = $pdo->prepare("
        SELECT
            pr.*,
            pp.id AS period_id,
            pp.country_id,
            pp.period_name,
            pp.start_date,
            pp.end_date,
            pp.payment_date,
            pp.status AS period_status,
            c.name AS country_name
        FROM payroll_runs pr
        INNER JOIN payroll_periods pp
            ON pp.id = pr.payroll_period_id
        INNER JOIN countries c
            ON c.id = pp.country_id
        WHERE pr.id = ?
          AND pr.company_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([
        $runId,
        $companyId
    ]);

    $run = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$run) {
        throw new RuntimeException('Payroll run not found.');
    }

    if ($run['status'] !== 'draft') {
        throw new RuntimeException(
            'This payroll run is locked. Only draft payroll runs can be calculated.'
        );
    }

    if ($run['period_status'] !== 'open') {
        throw new RuntimeException(
            'The payroll period must be open.'
        );
    }

    $periodStart = $run['start_date'];
    $periodEnd = $run['end_date'];
    $countryId = (int) $run['country_id'];

    if (
        !$periodStart ||
        !$periodEnd ||
        $periodStart > $periodEnd
    ) {
        throw new RuntimeException(
            'Invalid payroll period dates.'
        );
    }

    /*
     * 2. Confirm supported country and currency.
     */

    if (
        $run['currency_code'] !== 'KES' ||
        $countryId !== 1
    ) {
        throw new RuntimeException(
            'This calculator currently supports Kenyan KES payroll only.'
        );
    }

    /*
     * 3. Load company payroll settings.
     */

    $stmt = $pdo->prepare("
        SELECT *
        FROM company_payroll_settings
        WHERE company_id = ?
        LIMIT 1
    ");

    $stmt->execute([$companyId]);

    $companySettings = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$companySettings) {
        throw new RuntimeException(
            'Company payroll settings have not been configured.'
        );
    }

    if (
        $companySettings['salary_proration_method']
        !== 'calendar_days'
    ) {
        throw new RuntimeException(
            'This calculator currently supports calendar-day proration only.'
        );
    }

    /*
     * 4. Load applicable statutory rules.
     */

    $stmt = $pdo->prepare("
        SELECT *
        FROM payroll_statutory_rules
        WHERE country_id = ?
          AND is_active = 1
          AND effective_from <= ?
          AND (
              effective_to IS NULL
              OR effective_to >= ?
          )
        ORDER BY income_from ASC, rule_code ASC
    ");

    $stmt->execute([
        $countryId,
        $periodEnd,
        $periodEnd
    ]);

    $rules = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $ruleMap = [];

    foreach ($rules as $rule) {
        $ruleMap[$rule['rule_code']] = $rule;
    }

    $requiredRules = [
        'NSSF_TIER_1',
        'NSSF_TIER_2',
        'SHIF',
        'AHL_EMPLOYEE',
        'AHL_EMPLOYER',
        'PAYE_PERSONAL_RELIEF'
    ];

    foreach ($requiredRules as $code) {

        if (!isset($ruleMap[$code])) {
            throw new RuntimeException(
                'Missing or inactive statutory rule: ' . $code
            );
        }
    }

    $tier1 = $ruleMap['NSSF_TIER_1'];
    $tier2 = $ruleMap['NSSF_TIER_2'];

    if (
        $tier1['income_to'] === null ||
        $tier2['income_from'] === null ||
        $tier2['income_to'] === null
    ) {
        throw new RuntimeException(
            'NSSF tier limits are not configured correctly.'
        );
    }

    /*
     * 5. Load PAYE bands.
     */

    $payeBands = array_values(array_filter(
        $rules,
        fn($rule) =>
            $rule['rule_type'] === 'income_tax'
            && $rule['calculation_type'] === 'progressive'
            && str_starts_with(
                $rule['rule_code'],
                'PAYE_BAND_'
            )
    ));

    if (empty($payeBands)) {
        throw new RuntimeException(
            'PAYE tax bands were not found.'
        );
    }

    usort($payeBands, function ($a, $b) {
        return (float) $a['income_from']
            <=> (float) $b['income_from'];
    });

    /*
     * 6. Load payroll items.
     */

    $stmt = $pdo->prepare("
        SELECT *
        FROM payroll_items
        WHERE payroll_run_id = ?
          AND company_id = ?
        ORDER BY id ASC
        FOR UPDATE
    ");

    $stmt->execute([
        $runId,
        $companyId
    ]);

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($items)) {
        throw new RuntimeException(
            'Add employees to this payroll run before calculating.'
        );
    }

    $runTotals = [
        'gross' => 0.0,
        'taxable' => 0.0,
        'employee_deductions' => 0.0,
        'employer_contributions' => 0.0,
        'net' => 0.0
    ];

    /*
     * 7. Calculate each employee.
     */

    foreach ($items as $item) {

        $itemId = (int) $item['id'];
        $employeeId = (int) $item['employee_id'];

        if (!in_array(
            $item['status'],
            ['draft', 'calculated'],
            true
        )) {
            throw new RuntimeException(
                'An employee payroll item is not eligible for recalculation.'
            );
        }

        /*
         * Verify employee belongs to this company.
         */

        $stmt = $pdo->prepare("
            SELECT id, country_id, employment_status
            FROM employees
            WHERE id = ?
              AND company_id = ?
              AND archived_at IS NULL
            LIMIT 1
        ");

        $stmt->execute([
            $employeeId,
            $companyId
        ]);

        $employee = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$employee) {
            throw new RuntimeException(
                'An employee in this payroll run is invalid or archived.'
            );
        }

        if ((int) $employee['country_id'] !== $countryId) {
            throw new RuntimeException(
                'An employee country does not match the payroll country.'
            );
        }

        /*
         * 8. Load employment contract.
         */

        $stmt = $pdo->prepare("
            SELECT *
            FROM employment_contracts
            WHERE id = ?
              AND company_id = ?
              AND employee_id = ?
              AND status = 'active'
            LIMIT 1
        ");

        $stmt->execute([
            $item['contract_id'],
            $companyId,
            $employeeId
        ]);

        $contract = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$contract) {
            throw new RuntimeException(
                'An employee has no valid active employment contract.'
            );
        }

        if ($contract['pay_frequency'] !== 'monthly') {
            throw new RuntimeException(
                'Only monthly contracts are supported.'
            );
        }

        if ($contract['currency_code'] !== $run['currency_code']) {
            throw new RuntimeException(
                'An employee contract currency does not match the payroll currency.'
            );
        }

        /*
         * 9. Calculate contract overlap.
         */

        $contractStart = max(
            $periodStart,
            $contract['start_date']
        );

        $contractEnd = $contract['end_date']
            ? min($periodEnd, $contract['end_date'])
            : $periodEnd;

        if ($contractStart > $contractEnd) {
            throw new RuntimeException(
                'An employee contract does not overlap the payroll period.'
            );
        }

        $monthlyBasic = (float) $contract['basic_salary'];

        if ($monthlyBasic < 0) {
            throw new RuntimeException(
                'An employee has an invalid basic salary.'
            );
        }

        $basicSalary = payroll_monthly_proration(
            $monthlyBasic,
            $contractStart,
            $contractEnd
        );

        /*
         * 10. Load employee tax settings.
         */

        $stmt = $pdo->prepare("
            SELECT *
            FROM employee_payroll_settings
            WHERE company_id = ?
              AND employee_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $companyId,
            $employeeId
        ]);

        $employeeSettings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $taxResidency = $employeeSettings['tax_residency']
            ?? $companySettings['default_tax_residency'];

        $applyRelief = $employeeSettings['apply_personal_relief']
            ?? $companySettings['apply_personal_relief'];

        $reliefAmount = $employeeSettings['personal_relief_amount']
            ?? $ruleMap['PAYE_PERSONAL_RELIEF']['calculation_rate'];

        if (!in_array(
            $taxResidency,
            ['resident', 'non_resident'],
            true
        )) {
            throw new RuntimeException(
                'Invalid employee tax residency setting.'
            );
        }

        if ($taxResidency !== 'resident') {
            $applyRelief = 0;
        }

        /*
         * 11. Load employee-specific components.
         */

        $stmt = $pdo->prepare("
            SELECT
                epc.*,
                pcd.component_code,
                pcd.component_name,
                pcd.component_type,
                pcd.calculation_type,
                pcd.default_amount,
                pcd.default_rate,
                pcd.is_taxable,
                pcd.is_statutory,
                pcd.description
            FROM employee_payroll_components epc
            INNER JOIN payroll_component_definitions pcd
                ON pcd.id = epc.component_definition_id
               AND pcd.company_id = epc.company_id
            WHERE epc.company_id = ?
              AND epc.employee_id = ?
              AND epc.is_active = 1
              AND pcd.is_active = 1
              AND pcd.country_id = ?
              AND pcd.is_statutory = 0
              AND pcd.component_type IN (
                  'earning',
                  'employee_deduction'
              )
              AND epc.effective_from <= ?
              AND (
                  epc.effective_to IS NULL
                  OR epc.effective_to >= ?
              )
        ");

        $stmt->execute([
            $companyId,
            $employeeId,
            $countryId,
            $contractEnd,
            $contractStart
        ]);

        $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $allowances = 0.0;
        $taxableAllowances = 0.0;
        $otherEmployeeDeductions = 0.0;

        $componentRows = [];

        foreach ($assignments as $assignment) {

            $activeStart = max(
                $contractStart,
                $assignment['effective_from']
            );

            $activeEnd = $assignment['effective_to']
                ? min(
                    $contractEnd,
                    $assignment['effective_to']
                )
                : $contractEnd;

            if ($activeStart > $activeEnd) {
                continue;
            }

            $calculationType = $assignment['calculation_type'];

            $amount = 0.0;
            $rate = null;
            $base = null;

            if ($calculationType === 'fixed') {

                $monthlyAmount = $assignment['override_amount']
                    !== null
                    ? (float) $assignment['override_amount']
                    : (float) $assignment['default_amount'];

                $amount = payroll_monthly_proration(
                    $monthlyAmount,
                    $activeStart,
                    $activeEnd
                );

            } elseif ($calculationType === 'percentage') {

                $rate = $assignment['override_rate']
                    !== null
                    ? (float) $assignment['override_rate']
                    : (float) $assignment['default_rate'];

                if ($rate < 0 || $rate > 100) {
                    throw new RuntimeException(
                        'Invalid percentage for component '
                        . $assignment['component_code']
                    );
                }

                $base = payroll_monthly_proration(
                    $monthlyBasic,
                    $activeStart,
                    $activeEnd
                );

                $amount = payroll_round(
                    $base * $rate / 100
                );

            } else {
                throw new RuntimeException(
                    'Unsupported component calculation type: '
                    . $assignment['component_code']
                );
            }

            if ($amount < 0) {
                throw new RuntimeException(
                    'A payroll component cannot have a negative amount.'
                );
            }

            if ($amount == 0) {
                continue;
            }

            $isEarning = (
                $assignment['component_type'] === 'earning'
            );

            if ($isEarning) {

                $allowances += $amount;

                if ((int) $assignment['is_taxable'] === 1) {
                    $taxableAllowances += $amount;
                }

            } else {

                $otherEmployeeDeductions += $amount;
            }

            $componentRows[] = [
                'code' => $assignment['component_code'],
                'name' => $assignment['component_name'],
                'type' => $assignment['component_type'],
                'calculation_type' => $calculationType,
                'rate' => $rate,
                'base' => $base,
                'amount' => $amount,
                'taxable' => $assignment['is_taxable'],
                'statutory' => 0,
                'description' => $assignment['description']
            ];
        }

        $allowances = payroll_round($allowances);

        $taxableAllowances = payroll_round(
            $taxableAllowances
        );

        $otherEmployeeDeductions = payroll_round(
            $otherEmployeeDeductions
        );

        /*
         * 12. Calculate gross pay.
         */

        $overtime = 0.0;
        $bonus = 0.0;

        $grossPay = payroll_round(
            $basicSalary
            + $allowances
            + $overtime
            + $bonus
        );

        /*
         * 13. Calculate NSSF.
         */

        $nssfBase = min(
            $grossPay,
            (float) $tier2['income_to']
        );

        $tier1Base = min(
            $nssfBase,
            (float) $tier1['income_to']
        );

        $tier2Base = max(
            0,
            $nssfBase - (float) $tier2['income_from']
        );

        $nssfTier1 = payroll_round(
            $tier1Base
            * (float) $tier1['calculation_rate']
            / 100
        );

        $nssfTier2 = payroll_round(
            $tier2Base
            * (float) $tier2['calculation_rate']
            / 100
        );

        $nssfEmployee = payroll_round(
            $nssfTier1 + $nssfTier2
        );

        $nssfEmployer = $nssfEmployee;

        /*
         * 14. Calculate SHIF.
         */

        $shifRule = $ruleMap['SHIF'];

        $shifAmount = payroll_round(
            max(
                (float) $shifRule['minimum_amount'],
                $grossPay
                * (float) $shifRule['calculation_rate']
                / 100
            )
        );

        /*
         * 15. Calculate Affordable Housing Levy.
         */

        $ahlEmployeeRule = $ruleMap['AHL_EMPLOYEE'];
        $ahlEmployerRule = $ruleMap['AHL_EMPLOYER'];

        $ahlEmployee = payroll_round(
            $grossPay
            * (float) $ahlEmployeeRule['calculation_rate']
            / 100
        );

        $ahlEmployer = payroll_round(
            $grossPay
            * (float) $ahlEmployerRule['calculation_rate']
            / 100
        );

        /*
         * 16. Calculate PAYE taxable income.
         */

        $taxablePay = payroll_round(
            $basicSalary
            + $taxableAllowances
            - $nssfEmployee
            - $shifAmount
            - $ahlEmployee
        );

        $taxablePay = max(0, $taxablePay);

        /*
         * 17. Calculate PAYE before relief.
         */

        $payeBeforeRelief = payroll_progressive_tax(
            $taxablePay,
            $payeBands
        );

        /*
         * 18. Apply personal relief.
         */

        $personalRelief = (
            $taxResidency === 'resident'
            && (int) $applyRelief === 1
        )
            ? max(0, (float) $reliefAmount)
            : 0.0;

        $reliefUsed = min(
            $personalRelief,
            $payeBeforeRelief
        );

        $paye = payroll_round(
            max(0, $payeBeforeRelief - $reliefUsed)
        );

        /*
         * 19. Calculate employee deductions.
         */

        $totalEmployeeDeductions = payroll_round(
            $nssfEmployee
            + $shifAmount
            + $ahlEmployee
            + $paye
            + $otherEmployeeDeductions
        );

        /*
         * 20. Calculate employer contributions.
         */

        $totalEmployerContributions = payroll_round(
            $nssfEmployer
            + $ahlEmployer
        );

        /*
         * 21. Calculate net pay.
         */

        $netPay = payroll_round(
            $grossPay - $totalEmployeeDeductions
        );

        if ($netPay < 0) {
            throw new RuntimeException(
                'An employee has negative net pay. Review their deductions.'
            );
        }

        /*
         * 22. Build statutory component records.
         */

        $componentRows[] = [
            'code' => 'NSSF_EMPLOYEE',
            'name' => 'NSSF Employee Contribution',
            'type' => 'employee_deduction',
            'calculation_type' => 'percentage',
            'rate' => null,
            'base' => $nssfBase,
            'amount' => $nssfEmployee,
            'taxable' => 0,
            'statutory' => 1,
            'description' => 'Employee NSSF Tier 1 and Tier 2 contribution.'
        ];

        $componentRows[] = [
            'code' => 'NSSF_EMPLOYER',
            'name' => 'NSSF Employer Contribution',
            'type' => 'employer_contribution',
            'calculation_type' => 'percentage',
            'rate' => null,
            'base' => $nssfBase,
            'amount' => $nssfEmployer,
            'taxable' => 0,
            'statutory' => 1,
            'description' => 'Employer NSSF Tier 1 and Tier 2 contribution.'
        ];

        $componentRows[] = [
            'code' => 'SHIF',
            'name' => 'Social Health Insurance Fund',
            'type' => 'employee_deduction',
            'calculation_type' => 'percentage',
            'rate' => $shifRule['calculation_rate'],
            'base' => $grossPay,
            'amount' => $shifAmount,
            'taxable' => 0,
            'statutory' => 1,
            'description' => 'Employee SHIF contribution.'
        ];

        $componentRows[] = [
            'code' => 'AHL_EMPLOYEE',
            'name' => 'Affordable Housing Levy',
            'type' => 'employee_deduction',
            'calculation_type' => 'percentage',
            'rate' => $ahlEmployeeRule['calculation_rate'],
            'base' => $grossPay,
            'amount' => $ahlEmployee,
            'taxable' => 0,
            'statutory' => 1,
            'description' => 'Employee Affordable Housing Levy.'
        ];

        $componentRows[] = [
            'code' => 'AHL_EMPLOYER',
            'name' => 'Employer Affordable Housing Levy',
            'type' => 'employer_contribution',
            'calculation_type' => 'percentage',
            'rate' => $ahlEmployerRule['calculation_rate'],
            'base' => $grossPay,
            'amount' => $ahlEmployer,
            'taxable' => 0,
            'statutory' => 1,
            'description' => 'Employer Affordable Housing Levy.'
        ];

        $componentRows[] = [
            'code' => 'PAYE',
            'name' => 'PAYE Income Tax',
            'type' => 'employee_deduction',
            'calculation_type' => 'formula',
            'rate' => null,
            'base' => $taxablePay,
            'amount' => $paye,
            'taxable' => 0,
            'statutory' => 1,
            'description' => 'Progressive PAYE after applicable personal relief.'
        ];

        /*
         * 23. Save basic salary component.
         */

        $componentRows[] = [
            'code' => 'BASIC_SALARY',
            'name' => 'Basic Salary',
            'type' => 'earning',
            'calculation_type' => 'fixed',
            'rate' => null,
            'base' => $monthlyBasic,
            'amount' => $basicSalary,
            'taxable' => 1,
            'statutory' => 0,
            'description' => 'Contractual basic salary, prorated for the payroll period.'
        ];

        /*
         * 24. Replace previous component records.
         */

        $stmt = $pdo->prepare("
            DELETE FROM payroll_item_components
            WHERE payroll_item_id = ?
              AND company_id = ?
        ");

        $stmt->execute([
            $itemId,
            $companyId
        ]);

        foreach ($componentRows as $component) {

            payroll_insert_component(
                $pdo,
                $companyId,
                $itemId,
                $component
            );
        }

        /*
         * 25. Update existing payroll item.
         */

        $stmt = $pdo->prepare("
            UPDATE payroll_items
            SET
                basic_salary = ?,
                total_allowances = ?,
                total_overtime = ?,
                total_bonus = ?,
                gross_pay = ?,
                taxable_pay = ?,
                total_employee_deductions = ?,
                total_employer_contributions = ?,
                net_pay = ?,
                status = 'calculated',
                payment_date = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
              AND company_id = ?
              AND payroll_run_id = ?
              AND status IN ('draft', 'calculated')
        ");

        $stmt->execute([
            $basicSalary,
            $allowances,
            $overtime,
            $bonus,
            $grossPay,
            $taxablePay,
            $totalEmployeeDeductions,
            $totalEmployerContributions,
            $netPay,
            $run['payment_date'],
            $itemId,
            $companyId,
            $runId
        ]);

        if ($stmt->rowCount() > 1) {
            throw new RuntimeException(
                'Unexpected payroll item update result.'
            );
        }

        /*
         * 26. Update payroll run totals in memory.
         */

        $runTotals['gross'] += $grossPay;
        $runTotals['taxable'] += $taxablePay;

        $runTotals['employee_deductions']
            += $totalEmployeeDeductions;

        $runTotals['employer_contributions']
            += $totalEmployerContributions;

        $runTotals['net'] += $netPay;
    }

    /*
     * 27. Update payroll run summary.
     */

    $stmt = $pdo->prepare("
        UPDATE payroll_runs
        SET
            total_employees = ?,
            total_gross_pay = ?,
            total_taxable_pay = ?,
            total_employee_deductions = ?,
            total_employer_contributions = ?,
            total_net_pay = ?,
            processed_by = ?,
            processed_at = CURRENT_TIMESTAMP
        WHERE id = ?
          AND company_id = ?
          AND status = 'draft'
    ");

    $stmt->execute([
        count($items),
        payroll_round($runTotals['gross']),
        payroll_round($runTotals['taxable']),
        payroll_round($runTotals['employee_deductions']),
        payroll_round($runTotals['employer_contributions']),
        payroll_round($runTotals['net']),
        (int) $user['id'],
        $runId,
        $companyId
    ]);

    if ($stmt->rowCount() > 1) {
        throw new RuntimeException(
            'Unexpected payroll run update result.'
        );
    }

    /*
     * 28. Commit transaction.
     */

    $pdo->commit();

    set_flash(
        'success',
        'Payroll calculated successfully. Review all figures before approval.'
    );

    header('Location: ' . $runUrl);
    exit;

} catch (Throwable $exception) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Payroll calculation error: ' . $exception->getMessage()
    );

    set_flash(
        'error',
        'Payroll calculation failed: ' . $exception->getMessage()
    );

    header('Location: ' . $runUrl);
    exit;
}