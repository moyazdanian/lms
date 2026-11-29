<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\{User,Course,Section,Lesson,Enrollment,Order,Payment,OrderItem,InstructorEarning,Review,Quiz,QuizQuestion,QuizOption,Certificate,BlogPost,SupportTicket,SupportTicketMessage,Wishlist,Cart_item,Site_content,Footer,LegalPage,General_setting,InstructorApplication,PayoutRequest,Lesson_progress};
use Illuminate\Support\Facades\Storage;

$checks = [
 'users' => User::count(),
 'admins' => User::where('role','admin')->count(),
 'instructors' => User::where('role','instructor')->count(),
 'students' => User::where('role','student')->count(),
 'courses' => Course::count(),
 'approved' => Course::where('approval_status','approved')->count(),
 'pending' => Course::where('approval_status','pending_approval')->count(),
 'sections' => Section::count(),
 'lessons' => Lesson::count(),
 'enrollments' => Enrollment::count(),
 'orders' => Order::count(),
 'payments' => Payment::count(),
 'order_items' => OrderItem::count(),
 'earnings' => InstructorEarning::count(),
 'reviews' => Review::count(),
 'quizzes' => Quiz::count(),
 'questions' => QuizQuestion::count(),
 'options' => QuizOption::count(),
 'certificates' => Certificate::count(),
 'blog' => BlogPost::count(),
 'tickets' => SupportTicket::count(),
 'ticket_messages' => SupportTicketMessage::count(),
 'wishlist' => Wishlist::count(),
 'cart' => Cart_item::count(),
 'site_contents' => Site_content::count(),
 'footer' => Footer::count(),
 'legal' => LegalPage::count(),
 'settings' => General_setting::count(),
 'applications' => InstructorApplication::count(),
 'payouts' => PayoutRequest::count(),
 'progress' => Lesson_progress::count(),
];
foreach ($checks as $k=>$v) echo str_pad($k,18).": $v\n";

echo "\nDemo users:\n";
foreach (['admin@skillforge.demo','marcus@skillforge.demo','jordan@skillforge.demo'] as $email) {
  $u=User::where('email',$email)->first();
  echo $email.' => '.($u? $u->role.' / status '.$u->status : 'MISSING')."\n";
}
echo "\nFullstack course lessons: ".Lesson::whereHas('section',fn($q)=>$q->where('course_id',optional(Course::where('slug','fullstack-react-laravel')->first())->id))->count()."\n";
echo "Jordan enrollments:\n";
$j=User::where('email','jordan@skillforge.demo')->first();
foreach (Enrollment::where('user_id',$j->id)->with('course')->get() as $e) echo '- '.$e->course->title.' / '.$e->status.' / '.$e->progress."\n";

echo "\nMedia check:\n";
$missing=0;
foreach (Course::all() as $c) {
  foreach ([$c->thumbnail, $c->preview_video] as $path) {
    $disk = str_contains($path,'previews') ? 'private' : 'public';
    $ok = Storage::disk($disk)->exists($path);
    if(!$ok){echo "MISSING $disk:$path\n";$missing++;}
  }
}
foreach (Lesson::whereNotNull('video_url')->get() as $l) {
  if(!Storage::disk('private')->exists($l->video_url)){echo "MISSING private:{$l->video_url}\n";$missing++;}
}
echo $missing ? "$missing missing files\n" : "all course preview/lesson media present\n";
