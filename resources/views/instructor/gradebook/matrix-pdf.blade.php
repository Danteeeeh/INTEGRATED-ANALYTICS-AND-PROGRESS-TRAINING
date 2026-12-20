<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $matrix['term_label'] }} Gradebook — {{ $class->code }}</title>
    <style>
        @page { size: landscape; margin: 12mm; }
        body { font-family: Arial, sans-serif; font-size: 10px; color: #111827; margin: 0; }
        .toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
        .print-btn { background: #1e3a8a; color: #fff; border: 0; padding: 7px 14px; border-radius: 6px; cursor: pointer; font-weight: bold; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        .meta { font-size: 11px; color: #475569; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #64748b; padding: 4px 5px; text-align: center; }
        th.banner { background: #1e3a8a; color: #fff; font-size: 13px; letter-spacing: .08em; padding: 7px; }
        th.group { background: #475569; color: #fff; font-weight: bold; }
        th.sub { background: #cbd5e1; color: #0f172a; font-weight: bold; }
        th.week { background: #e2e8f0; color: #334155; font-size: 9px; }
        td.left { text-align: left; }
        td.total { background: #dcfce7; font-weight: bold; }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
    @php
        $weeks = $matrix['weeks'];
        $categories = $matrix['categories'];
        $totalCols = 2;
        foreach ($categories as $catDef) {
            foreach ($catDef['components'] as $compDef) {
                $totalCols += !empty($compDef['weekly']) ? count($weeks) : 1;
            }
        }
        $totalCols += 3;
    @endphp

    <div class="toolbar">
        <div>
            <h1>{{ $matrix['term_label'] }} Hybrid Gradebook Sheet — {{ $class->code }}</h1>
            <div class="meta">{{ $class->course?->code }} · {{ $class->course?->title }} · Section: {{ $class->section?->name ?? '—' }} · Instructor: {{ $class->instructor?->name ?? '—' }}</div>
        </div>
        <button class="print-btn" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <table>
        <thead>
            <tr>
                <th colspan="{{ $totalCols }}" class="banner">{{ $matrix['term_label'] }}</th>
            </tr>
            <tr>
                <th rowspan="2" class="group">Student ID</th>
                <th rowspan="2" class="group">Student Name</th>
                @foreach($categories as $catDef)
                    @php
                        $span = 0;
                        foreach ($catDef['components'] as $cDef) {
                            $span += !empty($cDef['weekly']) ? count($weeks) : 1;
                        }
                    @endphp
                    <th colspan="{{ $span }}" class="group">
                        {{ $catDef['label'] }} {{ rtrim(rtrim(number_format((float) $catDef['weight'], 2), '0'), '.') }}%
                    </th>
                @endforeach
                <th colspan="3" class="group">SUMMARY</th>
            </tr>
            <tr>
                @foreach($categories as $catDef)
                    @foreach($catDef['components'] as $compDef)
                        @php $span = !empty($compDef['weekly']) ? count($weeks) : 1; @endphp
                        <th colspan="{{ $span }}" class="sub">
                            {{ $compDef['label'] }} {{ rtrim(rtrim(number_format((float) $compDef['weight'], 2), '0'), '.') }}%
                        </th>
                    @endforeach
                @endforeach
                <th class="sub">Online (LMS)</th>
                <th class="sub">F2F / CS</th>
                <th class="sub">TOTAL %</th>
            </tr>
            <tr>
                <th colspan="2" class="week">Weekly Sub-Columns</th>
                @foreach($categories as $catDef)
                    @foreach($catDef['components'] as $compDef)
                        @if(!empty($compDef['weekly']))
                            @foreach($weeks as $w)
                                <th class="week">{{ $w }}</th>
                            @endforeach
                        @else
                            <th class="week">Score</th>
                        @endif
                    @endforeach
                @endforeach
                <th class="week">Auto</th>
                <th class="week">Input</th>
                <th class="week">Term</th>
            </tr>
        </thead>
        <tbody>
            @foreach($matrix['rows'] as $row)
                <tr>
                    <td class="left">{{ $row['student_identifier'] }}</td>
                    <td class="left"><strong>{{ $row['student']->name }}</strong></td>
                    @foreach($categories as $catDef)
                        @foreach($catDef['components'] as $compKey => $compDef)
                            @php $weekLabels = !empty($compDef['weekly']) ? $weeks : ['TERM']; @endphp
                            @foreach($weekLabels as $w)
                                @php $val = $row['cells']["{$compKey}.{$w}"]['score'] ?? null; @endphp
                                <td>{{ $val !== null ? rtrim(rtrim(number_format((float) $val, 2, '.', ''), '0'), '.') : '' }}</td>
                            @endforeach
                        @endforeach
                    @endforeach
                    <td>{{ $row['online_avg'] !== null ? number_format($row['online_avg'], 1).'%' : '—' }}</td>
                    <td>{{ $row['f2f_avg'] !== null ? number_format($row['f2f_avg'], 1).'%' : '—' }}</td>
                    <td class="total">{{ $row['term_total'] !== null ? number_format($row['term_total'], 2).'%' : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
