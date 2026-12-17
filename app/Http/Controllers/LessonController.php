<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Content\LessonRepository;
use Illuminate\Contracts\View\View;

class LessonController extends Controller
{
    public function __construct(private readonly LessonRepository $lessons) {}

    public function index(): View
    {
        return view('lessons.index', [
            'lessons' => $this->lessons->all(),
        ]);
    }

    public function show(string $lesson): View
    {
        $lessons = $this->lessons->all();
        $slugs = array_column($lessons, 'slug');
        $position = array_search($lesson, $slugs, true);

        abort_if($position === false, 404);

        return view('lessons.show', [
            'lesson' => $lessons[$position],
            'position' => $position + 1,
            'total' => count($lessons),
            'previous' => $position > 0 ? $lessons[$position - 1] : null,
            'next' => $position < count($lessons) - 1 ? $lessons[$position + 1] : null,
        ]);
    }
}
