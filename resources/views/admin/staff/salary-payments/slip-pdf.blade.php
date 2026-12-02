@php
    // Currency always follows the staff member's company (INR for India, AED for UAE).
    $currencySymbol = pdfCurrencySymbol($staff);
    $currencyCode = currencyCode($staff);
    $money = fn ($n) => formatAmount($n, 2, $staff);
    $fmtDate = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d-M-Y') : '-';

    $additions = collect($items)->where('type', 'addition')->values();
    $deductions = collect($items)->whereIn('type', ['deduction', 'advance'])->values();
    $grossTotal = $additions->sum('amount');
    $totalDeductions = $deductions->sum('amount');

    // 971526836553 -> +971 52 683 6553 (UAE numbers saved without spacing)
    $companyPhone = $company->phone ?? '';
    $phoneDigits = preg_replace('/\D/', '', $companyPhone);
    if (preg_match('/^(?:00)?971(\d{2})(\d{3})(\d{4})$/', $phoneDigits, $m)) {
        $companyPhone = "+971 {$m[1]} {$m[2]} {$m[3]}";
    }
    $companyWebsite = $company->website ?? '';

    $companyCityLine = $company ? collect([$company->city, $company->state, $company->pincode])->filter()->implode(', ') : '';
    $companyCityLine = trim($companyCityLine . ($company ? ($companyCityLine ? ', ' : '') . $company->country_label : ''));

    // Only the last 4 digits of the employee's account are printed.
    $maskedAccount = $staff->account_number
        ? str_repeat('X', max(strlen($staff->account_number) - 4, 0)) . substr($staff->account_number, -4)
        : null;

    $rowCount = max($additions->count(), $deductions->count(), 1);
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Salary Slip {{ $payment->expense_number }}</title>
    <style>
        {{ pdfCurrencyFontFace() }}
        @page {
            size: A4;
            margin: 36mm 10mm 20mm 10mm;
        }
        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            font-size: 10px;
            line-height: 1.35;
            color: #222;
            margin: 0;
            padding: 0;
        }

        /* Repeated on every page */
        .page-header {
            position: fixed;
            top: -30mm;
            left: 0;
            right: 0;
            height: 26mm;
        }
        .page-footer {
            position: fixed;
            bottom: -14mm;
            left: 0;
            right: 0;
            height: 10mm;
            border-top: 1px solid #405189;
            padding-top: 6px;
            font-size: 9.5px;
            color: #333;
        }
        .company-logo { height: 24mm; width: auto; }
        .doc-title { font-size: 22px; font-weight: bold; color: #405189; line-height: 1.1; }
        .doc-number { font-size: 10px; color: #333; margin-top: 2px; }

        table { border-collapse: collapse; }
        .layout { width: 100%; }
        .layout td { vertical-align: top; padding: 0; }

        .grid { width: 100%; border: 1px solid #405189; }
        .party th, .grid th {
            background-color: #405189;
            color: #fff;
            font-size: 9.5px;
            font-weight: bold;
            text-align: center;
            padding: 6px;
            border: 1px solid #405189;
        }
        .party .gap { border: none; padding: 0; }
        .party .cell {
            border: 1px solid #405189;
            padding: 8px 9px;
            font-size: 10px;
            line-height: 1.6;
            vertical-align: top;
            word-wrap: break-word;
        }
        .grid td { padding: 6px; font-size: 10px; border: 1px solid #405189; }
        .box-name { font-size: 11px; font-weight: bold; color: #111; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .bold { font-weight: bold; }

        .totals td { padding: 7px 8px; font-size: 10px; border: 1px solid #405189; }
        .totals .label { text-align: right; font-weight: bold; width: 70%; }
        .totals .value { text-align: right; white-space: nowrap; }
        .totals .grand td { background-color: #eef0f7; font-weight: bold; font-size: 11px; color: #405189; }

        .words {
            margin-top: 12px;
            padding: 8px 10px;
            background-color: #eef0f7;
            border-left: 4px solid #405189;
            font-size: 10px;
        }
        .words-label { font-weight: bold; color: #405189; }

        .panel { width: 100%; border: 1px solid #405189; }
        .panel th {
            background-color: #405189;
            color: #fff;
            font-size: 9.5px;
            font-weight: bold;
            text-align: left;
            padding: 6px 9px;
            letter-spacing: 0.3px;
        }
        .panel td { padding: 5px 9px; font-size: 10px; vertical-align: top; }
        .kv-key { width: 22%; color: #555; border-top: 1px solid #e3e6f0; }
        .kv-val { border-top: 1px solid #e3e6f0; }
        .terms { font-size: 9px; line-height: 1.7; color: #333; padding: 8px 9px !important; }

        .declaration {
            border: 1px dashed #9aa3c4;
            padding: 8px 10px;
            font-size: 9px;
            line-height: 1.55;
            color: #333;
        }
        .declaration-title { font-weight: bold; color: #405189; font-size: 10px; margin-bottom: 3px; }
        .signature-rule { border-top: 1px solid #333; margin: 4px 15px 0 15px; }
        .signature-line { font-weight: bold; font-size: 10.5px; margin-top: 4px; }
        .signature-company { font-size: 9.5px; color: #405189; font-weight: bold; margin-top: 2px; }
    </style>
</head>
<body>

    {{-- Header (every page) --}}
    <div class="page-header">
        <table class="layout">
            <tr>
                <td style="width: 50%;">
                    @php $logoDataUri = $company?->logo_data_uri; @endphp
                    @if($logoDataUri)
                        <img src="{{ $logoDataUri }}" class="company-logo" alt="">
                    @else
                        <div class="box-name" style="font-size: 14px; color: #405189;">{{ $company->name ?? config('app.name') }}</div>
                    @endif
                </td>
                <td style="width: 50%; text-align: right;">
                    <div class="doc-title">Salary Slip</div>
                    <div class="doc-number">#{{ $payment->expense_number }}</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Footer (every page) --}}
    <div class="page-footer">
        <table class="layout">
            <tr>
                <td style="width: 33%; text-align: left;">{{ $companyPhone }}</td>
                <td style="width: 34%; text-align: center;">{{ $company->email ?? '' }}</td>
                <td style="width: 33%; text-align: right;">{{ $companyWebsite }}</td>
            </tr>
        </table>
    </div>

    {{-- Employee / Company Info: one table so both boxes share the same height --}}
    <table class="party" style="width: 100%;">
        <tr>
            <th style="width: 49%;">Employee Details</th>
            <td class="gap" style="width: 2%;"></td>
            <th style="width: 49%;">Company Info</th>
        </tr>
        <tr>
            <td class="cell">
                <div class="box-name">{{ $staff->name }}</div>
                Designation: {{ $staff->position_name }}<br>
                @if($staff->mobile)Mobile: {{ $staff->mobile }}<br>@endif
                @if($staff->email){{ $staff->email }}<br>@endif
                Joining Date: {{ $fmtDate($staff->joining_date) }}
            </td>
            <td class="gap"></td>
            <td class="cell">
                <div class="box-name">{{ strtoupper($company->name ?? config('app.name')) }}</div>
                @if($company)
                    @if($company->address){!! nl2br(e($company->address)) !!}<br>@endif
                    @if($companyCityLine){{ $companyCityLine }}<br>@endif
                    @if($company->is_uae && $company->vat_number)<strong>TRN: {{ $company->vat_number }}</strong><br>@endif
                    @if(!$company->is_uae && $company->gst_number)<strong>GSTIN: {{ $company->gst_number }}</strong><br>@endif
                    @if($company->lrn_number)LRN No: {{ $company->lrn_number }}@endif
                @endif
            </td>
        </tr>
    </table>

    {{-- Pay period / dates --}}
    <table class="grid" style="margin-top: 12px;">
        <thead>
            <tr>
                <th style="width: 25%;">Pay Period</th>
                <th style="width: 25%;">Payment Date</th>
                <th style="width: 25%;">Payment Mode</th>
                <th style="width: 25%;">Currency</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-center">{{ $payment->expense_date->format('F Y') }}</td>
                <td class="text-center">{{ $fmtDate($payment->expense_date) }}</td>
                <td class="text-center">{{ $payment->paymentMode->name ?? '-' }}</td>
                <td class="text-center">{{ $currencyCode }}</td>
            </tr>
        </tbody>
    </table>

    {{-- Earnings & deductions --}}
    <table class="grid" style="margin-top: 10px;">
        <thead>
            <tr>
                <th style="width: 32%;">Earnings</th>
                <th style="width: 18%;">Amount ({{ $currencySymbol }})</th>
                <th style="width: 32%;">Deductions</th>
                <th style="width: 18%;">Amount ({{ $currencySymbol }})</th>
            </tr>
        </thead>
        <tbody>
            @for($i = 0; $i < $rowCount; $i++)
            @php $earning = $additions[$i] ?? null; $deduction = $deductions[$i] ?? null; @endphp
            <tr>
                <td class="text-left">{{ $earning['description'] ?? '' }}</td>
                <td class="text-right">{{ $earning ? $money($earning['amount']) : '' }}</td>
                <td class="text-left">{{ $deduction['description'] ?? ($i === 0 ? '-' : '') }}</td>
                <td class="text-right">{{ $deduction ? $money($deduction['amount']) : ($i === 0 ? $money(0) : '') }}</td>
            </tr>
            @endfor
        </tbody>
    </table>

    {{-- Totals --}}
    <table class="totals" style="width: 100%; margin-top: 10px;">
        <tr>
            <td class="label">Gross Earnings</td>
            <td class="value">{{ $currencySymbol }} {{ $money($grossTotal) }}</td>
        </tr>
        <tr>
            <td class="label">Total Deductions</td>
            <td class="value">- {{ $currencySymbol }} {{ $money($totalDeductions) }}</td>
        </tr>
        <tr class="grand">
            <td class="label">Net Pay</td>
            <td class="value">{{ $currencySymbol }} {{ $money($payment->grand_total) }}</td>
        </tr>
    </table>

    {{-- Amount in words --}}
    <div class="words">
        <span class="words-label">Net pay in words:</span> {{ amountInWords($payment->grand_total, $staff) }}
    </div>

    {{-- Employee bank details --}}
    @if($staff->bank_name || $maskedAccount)
    <table class="panel" style="margin-top: 12px; page-break-inside: avoid;">
        <tr><th colspan="2">Employee Bank Details</th></tr>
        @if($staff->bank_name)
        <tr><td class="kv-key">Bank</td><td class="kv-val">{{ $staff->bank_name }}</td></tr>
        @endif
        @if($maskedAccount)
        <tr><td class="kv-key">Account No.</td><td class="kv-val bold">{{ $maskedAccount }}</td></tr>
        @endif
        @if($staff->ifsc_code)
        <tr><td class="kv-key">IFSC</td><td class="kv-val">{{ $staff->ifsc_code }}</td></tr>
        @endif
    </table>
    @endif

    {{-- Notes --}}
    @if($payment->notes)
    <table class="panel" style="margin-top: 12px;">
        <tr><th>Notes</th></tr>
        <tr><td class="terms">{!! nl2br(e($payment->notes)) !!}</td></tr>
    </table>
    @endif

    {{-- Declaration + signatures --}}
    <table class="layout" style="margin-top: 16px; page-break-inside: avoid;">
        <tr>
            <td style="width: 58%; vertical-align: bottom;">
                <div class="declaration">
                    <div class="declaration-title">Declaration</div>
                    This is a computer-generated salary slip. Please report any discrepancy within 2 working days from the date of receipt.
                </div>
                <div style="height: 34px;"></div>
                <div class="signature-rule" style="margin-left: 0; width: 60%;"></div>
                <div class="signature-line">Employee Signature</div>
                <div class="signature-company">&nbsp;</div>
            </td>
            <td style="width: 4%;"></td>
            <td style="width: 38%; text-align: center; vertical-align: bottom;">
                @php $stampDataUri = $company?->stamp_data_uri; @endphp
                @if($stampDataUri)
                    <img src="{{ $stampDataUri }}" style="height: 115px; width: auto;" alt="">
                @else
                    <div style="height: 60px;"></div>
                @endif
                <div class="signature-rule"></div>
                <div class="signature-line">Authorised Signatory</div>
                <div class="signature-company">For, {{ $company->name ?? config('app.name') }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
