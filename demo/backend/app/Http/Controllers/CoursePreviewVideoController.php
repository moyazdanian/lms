<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Support\DemoMode;
use App\Support\MediaDiskResolver;
use App\Support\MediaStreamer;
use Illuminate\Http\Request;

class CoursePreviewVideoController extends Controller
{
    public function show(Request $request, Course $course)
    {
        $user = $request->user();

        // In the public demo the course preview is the main marketing asset:
        // visitors must be able to watch it without an account. The route is
        // already rate limited by `throttle:video-preview`.
        if (! DemoMode::enabled()) {
            abort_unless(
                $user && ((int) $user->id === (int) $course->instructor_id || $user->role === 'admin'),
                403
            );
        }

        return MediaStreamer::serve(
            $request,
            MediaDiskResolver::resolve($course, 'preview_video'),
            $course->preview_video,
            'course-preview-' . $course->id . '.mp4'
        );
    }
}
