<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Employee;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalSearchController extends Controller
{
    /**
     * Search school data (students, employees, books) for the top bar.
     * Each type is only searched when the user has permission to view it,
     * and rows are limited to the schools the user can see.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $term = trim((string) $request->input('q'));

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $results = [];

        if ($user->hasPermission('students.view')) {
            $students = Student::query()
                ->visibleTo($user)
                ->with('school:id,name')
                ->where(function ($query) use ($like) {
                    $query->where('full_name', 'like', $like)
                        ->orWhere('nisn', 'like', $like)
                        ->orWhere('nis', 'like', $like)
                        ->orWhere('classroom', 'like', $like)
                        ->orWhere('guardian_name', 'like', $like);
                })
                ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
                ->orderBy('full_name')
                ->limit(5)
                ->get();

            foreach ($students as $student) {
                $details = array_filter([
                    $student->nisn ? 'NISN '.$student->nisn : null,
                    $student->classroom ? 'Kelas '.$student->classroom : null,
                    $student->school?->name,
                ]);

                $results[] = [
                    'type' => 'student',
                    'id' => $student->id,
                    'label' => $student->full_name,
                    'sublabel' => implode(' · ', $details),
                    'href' => '/students/'.$student->id,
                ];
            }
        }

        if ($user->hasPermission('employees.view')) {
            $employees = Employee::query()
                ->visibleTo($user)
                ->with('school:id,name')
                ->where(function ($query) use ($like) {
                    $query->where('full_name', 'like', $like)
                        ->orWhere('employee_number', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('position', 'like', $like);
                })
                ->orderBy('full_name')
                ->limit(5)
                ->get();

            foreach ($employees as $employee) {
                $details = array_filter([
                    $employee->employee_number ? 'NIP '.$employee->employee_number : null,
                    $employee->position,
                    $employee->school?->name,
                ]);

                $results[] = [
                    'type' => 'employee',
                    'id' => $employee->id,
                    'label' => $employee->full_name,
                    'sublabel' => implode(' · ', $details),
                    'href' => '/employees/'.$employee->id,
                ];
            }
        }

        if ($user->hasPermission('library.view')) {
            $books = Book::query()
                ->visibleTo($user)
                ->where(function ($query) use ($like) {
                    $query->where('title', 'like', $like)
                        ->orWhere('author', 'like', $like)
                        ->orWhere('isbn', 'like', $like)
                        ->orWhere('barcode', 'like', $like);
                })
                ->orderBy('title')
                ->limit(5)
                ->get();

            foreach ($books as $book) {
                $details = array_filter([
                    $book->author,
                    $book->isbn ? 'ISBN '.$book->isbn : null,
                    $book->available_copies.'/'.$book->total_copies.' tersedia',
                ]);

                $results[] = [
                    'type' => 'book',
                    'id' => $book->id,
                    'label' => $book->title,
                    'sublabel' => implode(' · ', $details),
                    'href' => '/library/books/'.$book->id,
                ];
            }
        }

        return response()->json(['results' => $results]);
    }
}
