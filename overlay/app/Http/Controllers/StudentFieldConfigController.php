<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\StudentFieldConfigLog;
use App\Services\Students\StudentFieldConfigService;
use Illuminate\Http\Request;

class StudentFieldConfigController extends Controller
{
    public function index(Request $r, StudentFieldConfigService $svc)
    {
        $this->authorizeConfig($r);

        $years = AcademicYear::orderByDesc('starts_on')->get();
        $currentYear = AcademicYear::current() ?? $years->first();
        $selectedYearId = (int) ($r->query('year_id') ?: ($currentYear?->id ?? 0));
        $selectedYear = $years->firstWhere('id', $selectedYearId) ?? $currentYear;

        $grouped = $svc->groupedForYear($selectedYear?->id);
        $logs = $selectedYear
            ? StudentFieldConfigLog::with('actor')
                ->where('academic_year_id', $selectedYear->id)
                ->orderByDesc('id')
                ->limit(25)
                ->get()
            : collect();

        return view('students.field_config', [
            'years' => $years,
            'selectedYear' => $selectedYear,
            'grouped' => $grouped,
            'logs' => $logs,
        ]);
    }

    public function update(Request $r, StudentFieldConfigService $svc)
    {
        $this->authorizeConfig($r);

        $v = $r->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'fields' => 'nullable|array',
        ]);

        $svc->saveForYear((int) $v['academic_year_id'], $v['fields'] ?? [], $r->user()->id);

        return redirect()
            ->route('students.field_config', ['year_id' => $v['academic_year_id']])
            ->with('status', 'Student registration field settings saved for the selected Academic Year.');
    }

    public function copy(Request $r, StudentFieldConfigService $svc)
    {
        $this->authorizeConfig($r);

        $v = $r->validate([
            'from_year_id' => 'required|exists:academic_years,id',
            'to_year_id' => 'required|exists:academic_years,id|different:from_year_id',
        ]);

        $count = $svc->copyYear((int) $v['from_year_id'], (int) $v['to_year_id'], $r->user()->id);

        return redirect()
            ->route('students.field_config', ['year_id' => $v['to_year_id']])
            ->with('status', "Copied {$count} field settings to the target Academic Year.");
    }

    public function json(Request $r, AcademicYear $year, StudentFieldConfigService $svc)
    {
        abort_unless($r->user()?->can('students.create') || $r->user()?->can('students.update'), 403);

        return response()->json([
            'academic_year_id' => $year->id,
            'academic_year_name' => $year->name,
            'fields' => $svc->forYear($year->id),
        ]);
    }

    private function authorizeConfig(Request $r): void
    {
        $u = $r->user();
        abort_unless(
            $u && ($u->hasAnyRole(['super_admin', 'principal']) || $u->can('management.settings')),
            403,
            'Only Super Admin or Principal may configure academic-year registration fields.'
        );
    }
}
