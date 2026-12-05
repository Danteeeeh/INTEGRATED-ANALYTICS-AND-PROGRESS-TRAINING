<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\StudentGradeRecord;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OfficialGradeController extends Controller
{
    public function index(Request $request): View
    {
        $records = StudentGradeRecord::with(['class.course', 'academicPeriod', 'sheet'])
            ->where('student_id', $request->user()->id)
            ->where('is_official', true)
            ->whereIn('status', [StudentGradeRecord::STATUS_PUBLISHED, StudentGradeRecord::STATUS_LOCKED])
            ->latest('published_at')
            ->get();

        return view('student.grading.official', compact('records'));
    }
}
