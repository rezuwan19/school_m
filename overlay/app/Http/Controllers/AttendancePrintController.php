<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\Teacher;
use App\Services\Attendance\AttendanceReportBuilder;
use App\Support\AttendanceReportPdf;
use App\Support\SchoolTime;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendancePrintController extends Controller
{
    public function index(Request $r)
    {
        $u = $r->user();
        abort_unless($u && $u->can('attendance.print'), 403, 'You do not have permission to print attendance PDFs.');

        $tz = SchoolTime::timezone();
        $now = Carbon::now($tz);

        $sections = Section::with('schoolClass')
            ->get()
            ->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])
            ->values();

        $canSeeHead = $u->hasAnyRole(['super_admin', 'principal']);
        $teachers = Teacher::attendanceTracked()
            ->with(['user.roles'])
            ->where('status', 'active')
            ->when(! $canSeeHead, fn ($q) => $q->whereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
            ->orderBy('employee_no')
            ->get();

        $currentYear = (int) (AcademicYear::current()?->starts_on?->year ?: $now->year);

        return view('attendance.print-center', [
            'sections' => $sections,
            'teachers' => $teachers,
            'today' => $now->toDateString(),
            'currentWeekStart' => $now->copy()->startOfWeek(Carbon::SATURDAY)->toDateString(),
            'currentMonth' => $now->format('Y-m'),
            'currentYear' => $currentYear,
        ]);
    }

    /**
     * Primary A4 Landscape HTML Print Sheet (@page { size: A4 landscape; }).
     */
    public function sheet(Request $r, AttendanceReportBuilder $builder)
    {
        $u = $r->user();
        abort_unless($u && $u->can('attendance.print'), 403, 'You do not have permission to print attendance PDFs.');

        $report = $builder->buildFromRequest($r);

        return view('attendance.print-landscape', [
            'report' => $report,
        ]);
    }

    /**
     * Pure-PHP A4 Landscape PDF 1.4 binary endpoint (inline or attachment).
     */
    public function pdf(Request $r, AttendanceReportBuilder $builder)
    {
        $u = $r->user();
        abort_unless($u && $u->can('attendance.print'), 403, 'You do not have permission to print attendance PDFs.');

        $report = $builder->buildFromRequest($r);
        [$doc, $filename] = $this->toPdfDocument($report);

        $binary = AttendanceReportPdf::render($doc);
        $disposition = $r->boolean('download') ? 'attachment' : 'inline';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Cache-Control' => 'private, max-age=30',
        ]);
    }

    /**
     * Convert the normalized report DTO into an A4 Landscape AttendanceReportPdf specification.
     *
     * @param  array<string, mixed>  $report
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function toPdfDocument(array $report): array
    {
        $type = (string) $report['type'];
        $period = (string) $report['period'];
        $params = $report['params'];
        $showTimes = (bool) ($params['show_times'] ?? true);
        $monthLayout = (string) ($params['month_layout'] ?? 'full');

        $summaryItems = array_map(
            static fn (array $kpi): string => $kpi['label'] . ': ' . $kpi['value'],
            $report['kpis'] ?? []
        );

        $sections = match ($period) {
            'daily' => $this->buildDailyPdfSections($report, $showTimes),
            'weekly' => $this->buildMatrixPdfSections($report, $showTimes, false),
            'monthly' => $this->buildMatrixPdfSections($report, $showTimes, $showTimes || $monthLayout === 'split'),
            'yearly' => $this->buildYearlyPdfSections($report),
        };

        $compact = in_array($period, ['weekly', 'monthly', 'yearly'], true);

        $doc = [
            'landscape' => true,
            'compact' => $compact,
            'signatures' => ['Prepared By', 'Headmaster', 'Principal'],
            'school_name' => (string) ($report['school']['name'] ?? 'School Management System'),
            'school_address' => $report['school']['address'] ?? null,
            'school_phone' => $report['school']['phone'] ?? null,
            'title' => (string) $report['title'],
            'subtitle' => (string) $report['subtitle'],
            'generated_at' => (string) $report['generated_at'],
            'generated_by' => (string) $report['generated_by'],
            'summary_items' => $summaryItems,
            'sections' => $sections,
        ];

        return [$doc, $this->buildFilename($type, $period, $params)];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<array<string, mixed>>
     */
    private function buildDailyPdfSections(array $report, bool $showTimes): array
    {
        $isTeacher = $report['type'] === 'teacher';
        $metaLabel = $isTeacher ? 'Designation' : 'Roll & Section';

        $columns = [
            ['label' => 'SL', 'width' => 26, 'align' => 'right'],
            ['label' => 'ID', 'width' => 64],
            ['label' => 'Name', 'width' => $showTimes ? 150 : 195],
            ['label' => $metaLabel, 'width' => $showTimes ? 105 : 135],
            ['label' => 'Shift', 'width' => 104, 'align' => 'center'],
            ['label' => 'Status', 'width' => 60, 'align' => 'center'],
        ];

        if ($showTimes) {
            $columns[] = ['label' => 'Check-In', 'width' => 60, 'align' => 'center'];
            $columns[] = ['label' => 'Check-Out', 'width' => 60, 'align' => 'center'];
            $columns[] = ['label' => 'Work Hrs', 'width' => 54, 'align' => 'center'];
        }

        $columns[] = ['label' => 'Late / Early', 'width' => 68, 'align' => 'center'];
        $columns[] = ['label' => 'Remarks', 'width' => $showTimes ? 105 : 140];

        $pdfSections = [];
        foreach ($report['groups'] as $g) {
            $rows = [];
            foreach ($g['rows'] as $r) {
                $cells = [
                    (string) $r['sl'],
                    (string) $r['uid'],
                    (string) $r['name'],
                    (string) $r['meta'],
                    (string) $r['shift'],
                    (string) $r['status'],
                ];
                if ($showTimes) {
                    $cells[] = (string) $r['check_in'];
                    $cells[] = (string) $r['check_out'];
                    $cells[] = (string) $r['work_hours'];
                }
                $cells[] = (string) $r['late_early'];
                $cells[] = (string) $r['remarks'];
                $rows[] = $cells;
            }

            $pdfSections[] = [
                'heading' => $g['heading'],
                'subheading' => $g['subheading'],
                'font_size' => 7.8,
                'cell_pad' => 3.0,
                'columns' => $columns,
                'rows' => $rows,
            ];
        }

        return $pdfSections;
    }

    /**
     * Build Weekly (7-day) or Monthly (1-31 full or 1-15 / 16-31 split) A4 Landscape PDF sections.
     *
     * @param  array<string, mixed>  $report
     * @return list<array<string, mixed>>
     */
    private function buildMatrixPdfSections(array $report, bool $showTimes, bool $splitHalfMonth): array
    {
        $isWeekly = $report['period'] === 'weekly';
        $pdfSections = [];

        foreach ($report['groups'] as $g) {
            $allDays = $g['days'] ?? [];
            $totalDays = count($allDays);

            $slices = ($splitHalfMonth && $totalDays > 15)
                ? [
                    ['offset' => 0, 'length' => 15, 'tag' => ' (Days 01-15)'],
                    ['offset' => 15, 'length' => $totalDays - 15, 'tag' => ' (Days 16-' . sprintf('%02d', $totalDays) . ')'],
                ]
                : [
                    ['offset' => 0, 'length' => $totalDays, 'tag' => ''],
                ];

            foreach ($slices as $sIdx => $slice) {
                $daySlice = array_slice($allDays, $slice['offset'], $slice['length']);
                $isFull31 = ! $isWeekly && ! $splitHalfMonth;

                $columns = [
                    ['label' => 'SL', 'width' => $isFull31 ? 20 : 22, 'align' => 'right'],
                    ['label' => 'Name & ID', 'width' => $isFull31 ? 126 : 138],
                ];

                $dayColW = $isWeekly ? 76.0 : ($splitHalfMonth ? 34.0 : 17.5);
                foreach ($daySlice as $d) {
                    $hdr = $isWeekly
                        ? ($d['dow'] . ' ' . $d['day_num'] . ($d['is_half_day'] ? "\nHalf" : ($d['is_holiday'] ? "\nHol" : '')))
                        : ($d['day_num'] . "\n" . $d['dow_short']);

                    $fillGray = $d['is_holiday'] ? 0.91 : ($d['is_half_day'] ? 0.955 : null);
                    $columns[] = [
                        'label' => $hdr,
                        'width' => $dayColW,
                        'align' => 'center',
                        'fill_gray' => $fillGray,
                    ];
                }

                $columns[] = ['label' => 'Att', 'width' => $isFull31 ? 22 : 28, 'align' => 'right'];
                $columns[] = ['label' => 'P', 'width' => $isFull31 ? 20 : 24, 'align' => 'right'];
                $columns[] = ['label' => 'L', 'width' => $isFull31 ? 20 : 24, 'align' => 'right'];
                $columns[] = ['label' => 'A', 'width' => $isFull31 ? 20 : 24, 'align' => 'right'];
                $columns[] = ['label' => 'LV', 'width' => $isFull31 ? 20 : 24, 'align' => 'right'];
                $columns[] = ['label' => 'Rate', 'width' => $isFull31 ? 30 : 36, 'align' => 'right'];

                $rows = [];
                foreach ($g['rows'] as $r) {
                    $personCell = $isFull31
                        ? ($r['name'] . ' (' . $r['uid'] . ')')
                        : ($r['name'] . "\n" . $r['uid'] . ' - ' . $r['meta']);

                    $rowCells = [
                        (string) $r['sl'],
                        $personCell,
                    ];

                    $cellSlice = array_slice($r['cells'], $slice['offset'], $slice['length']);
                    foreach ($cellSlice as $c) {
                        $code = (string) $c['code'];
                        if (! $showTimes || $code === 'H' || $code === '-') {
                            $rowCells[] = $code;
                        } elseif ($isWeekly) {
                            $inStr = $c['in'] !== '' ? $c['in'] : '-';
                            $outStr = $c['out'] !== '' ? $c['out'] : ($code === 'INC' ? 'No Out' : '-');
                            $rowCells[] = ($c['in'] !== '' || $c['out'] !== '')
                                ? ($code . "\n" . $inStr . "\n" . $outStr)
                                : $code;
                        } else {
                            $inStr = $c['in_compact'] !== '' ? $c['in_compact'] : '-';
                            $outStr = $c['out_compact'] !== '' ? $c['out_compact'] : '-';
                            $rowCells[] = ($c['in_compact'] !== '' || $c['out_compact'] !== '')
                                ? ($code . "\n" . $inStr . "\n" . $outStr)
                                : $code;
                        }
                    }

                    $sum = $r['summary'];
                    $rowCells[] = (string) $sum['attended'];
                    $rowCells[] = (string) $sum['present'];
                    $rowCells[] = (string) $sum['late'];
                    $rowCells[] = (string) $sum['absent'];
                    $rowCells[] = (string) $sum['leave'];
                    $rowCells[] = number_format((float) $sum['rate'], 0) . '%';

                    $rows[] = $rowCells;
                }

                $pdfSections[] = [
                    'heading' => $g['heading'] . $slice['tag'],
                    'subheading' => $sIdx === 0 ? $g['subheading'] : 'Continued',
                    'font_size' => $isFull31 ? 6.6 : ($isWeekly ? 7.2 : 6.8),
                    'cell_pad' => $isFull31 ? 1.5 : 2.2,
                    'columns' => $columns,
                    'rows' => $rows,
                    'footer_note' => 'Legend: P = Present | L = Late | A = Absent | LV = Approved Leave | H = Holiday | INC = Incomplete Punch',
                ];
            }
        }

        return $pdfSections;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<array<string, mixed>>
     */
    private function buildYearlyPdfSections(array $report): array
    {
        $pdfSections = [];

        foreach ($report['groups'] as $g) {
            $columns = [
                ['label' => 'SL', 'width' => 22, 'align' => 'right'],
                ['label' => 'Name & ID', 'width' => 145],
            ];

            foreach ($g['months'] ?? [] as $m) {
                $columns[] = [
                    'label' => $m['short'] . "\n(" . $m['working_days'] . 'd)',
                    'width' => 41,
                    'align' => 'center',
                ];
            }

            $columns[] = ['label' => 'Att/Wk', 'width' => 40, 'align' => 'center'];
            $columns[] = ['label' => 'P', 'width' => 24, 'align' => 'right'];
            $columns[] = ['label' => 'L', 'width' => 24, 'align' => 'right'];
            $columns[] = ['label' => 'A', 'width' => 24, 'align' => 'right'];
            $columns[] = ['label' => 'LV', 'width' => 24, 'align' => 'right'];
            $columns[] = ['label' => 'Rate', 'width' => 38, 'align' => 'right'];

            $rows = [];
            foreach ($g['rows'] as $r) {
                $rowCells = [
                    (string) $r['sl'],
                    $r['name'] . "\n" . $r['uid'] . ' - ' . $r['meta'],
                ];

                foreach ($r['cells'] as $c) {
                    if ((int) $c['working'] === 0) {
                        $rowCells[] = '-';
                    } else {
                        $rowCells[] = $c['attended'] . '/' . $c['working'] . "\n" . number_format((float) $c['rate'], 0) . '%';
                    }
                }

                $sum = $r['summary'];
                $rowCells[] = $sum['attended'] . '/' . $sum['working'];
                $rowCells[] = (string) $sum['present'];
                $rowCells[] = (string) $sum['late'];
                $rowCells[] = (string) $sum['absent'];
                $rowCells[] = (string) $sum['leave'];
                $rowCells[] = number_format((float) $sum['rate'], 1) . '%';

                $rows[] = $rowCells;
            }

            $pdfSections[] = [
                'heading' => $g['heading'],
                'subheading' => $g['subheading'],
                'font_size' => 7.0,
                'cell_pad' => 2.2,
                'columns' => $columns,
                'rows' => $rows,
            ];
        }

        return $pdfSections;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function buildFilename(string $type, string $period, array $params): string
    {
        $prefix = $type === 'teacher' ? 'Teacher' : 'Student';
        $teacherUid = trim((string) ($params['teacher_uid'] ?? ''));

        if ($type === 'teacher' && $teacherUid !== '' && $period === 'monthly') {
            $safeUid = preg_replace('/[^A-Za-z0-9\-_]/', '', $teacherUid) ?: 'teacher';

            return "Teacher-{$safeUid}-Attendance-{$params['month']}.pdf";
        }

        return match ($period) {
            'daily' => "{$prefix}-Attendance-Daily-{$params['date']}.pdf",
            'weekly' => "{$prefix}-Attendance-Weekly-{$params['week_start']}.pdf",
            'monthly' => "{$prefix}-Attendance-Monthly-{$params['month']}.pdf",
            'yearly' => "{$prefix}-Attendance-Yearly-{$params['year']}.pdf",
        };
    }
}
