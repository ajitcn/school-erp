<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Remove a student only when no dependent activity or account would be lost. */
class StudentRemovalService
{
    /** Check dependencies and record the deletion within the same transaction. */
    public function remove(Student $student, AuditService $audit): void
    {
        $photoPath = DB::transaction(function () use ($student, $audit): ?string {
            $student = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            if (filled($student->password)) {
                throw ValidationException::withMessages(['student' => 'This student has a portal account and cannot be removed.']);
            }

            if ($student->enrollments()->where('branch_id', '!=', $student->branch_id)->exists()) {
                throw ValidationException::withMessages(['student' => 'This student has enrollment history in another branch and cannot be removed.']);
            }

            if (Admission::query()->where('student_id', $student->id)->get()->contains(fn (Admission $admission): bool => filled($admission->documents) || (int) $admission->branch_id !== (int) $student->branch_id)) {
                throw ValidationException::withMessages(['student' => 'This student has admission documents or history in another branch and cannot be removed.']);
            }

            $allowedTables = ['students', 'student_enrollments', 'admissions', 'guardian_student'];
            foreach (Schema::getTables() as $tableInfo) {
                $table = $tableInfo['name'] ?? null;
                if (! $table || in_array($table, $allowedTables, true) || ! Schema::hasColumn($table, 'student_id')) {
                    continue;
                }

                if (DB::table($table)->where('student_id', $student->id)->exists()) {
                    throw ValidationException::withMessages(['student' => 'This student has linked activity or an account and cannot be removed.']);
                }
            }

            $photoPath = $student->photo_path;
            $audit->record('student.deleted', $student, ['student_id' => $student->student_id, 'branch_id' => $student->branch_id]);
            $student->delete();

            return $photoPath;
        });

        if ($photoPath) {
            Storage::disk('local')->delete($photoPath);
        }
    }
}
