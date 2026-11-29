<?php

namespace Database\Seeders;

use App\Models\AdminNotification;
use App\Models\BlogPost;
use App\Models\Cart_item;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Footer;
use App\Models\General_setting;
use App\Models\InstructorApplication;
use App\Models\InstructorEarning;
use App\Models\Instructors_profile;
use App\Models\LegalPage;
use App\Models\Lesson;
use App\Models\Lesson_progress;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PayoutRequest;
use App\Models\Quiz;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\Review;
use App\Models\Section;
use App\Models\Site_content;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The complete public demo dataset.
 *
 * Everything here is fictional and safe to publish. The seeder is written for
 * `migrate:fresh`: it assumes an empty database, creates every row itself and
 * installs the generated media from database/demo-media. `php artisan
 * demo:reset` wraps it so visitors can never leave visible damage behind.
 */
class DemoSeeder extends Seeder
{
    /** One password for every demo account, shown on the login page. */
    public const PASSWORD = 'Demo1234!';

    public const ADMIN_EMAIL = 'admin@skillforge.demo';
    public const INSTRUCTOR_EMAIL = 'marcus@skillforge.demo';
    public const STUDENT_EMAIL = 'jordan@skillforge.demo';

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, Course> */
    private array $courses = [];

    private int $orderSequence = 1;

    private string $passwordHash = '';

    public function run(): void
    {
        $this->passwordHash = Hash::make(self::PASSWORD);
        mt_srand(20261128);

        $this->installMedia();
        $this->seedSettings();
        $categories = $this->seedCategories();
        $this->seedUsers();
        $this->seedCoupons();
        $this->seedCourses($categories);
        $this->seedEnrollmentsAndSales();
        $this->seedReviews();
        $this->seedQuiz();
        $this->seedCertificate();
        $this->seedBlog();
        $this->seedInstructorExtras();
        $this->seedSupport();
        $this->seedSiteContent();
        $this->seedFooterAndLegal();

        $this->command?->info('Demo data ready — student: '.self::STUDENT_EMAIL.', instructor: '.self::INSTRUCTOR_EMAIL.', admin: '.self::ADMIN_EMAIL);
    }

    // ---------------------------------------------------------------------
    // Media
    // ---------------------------------------------------------------------

    /**
     * Copy the generated assets next to Laravel's public/private disk roots.
     * The files are part of the image, so a reset never needs the internet.
     */
    private function installMedia(): void
    {
        $source = database_path('demo-media');

        if (! File::isDirectory($source)) {
            throw new RuntimeException(
                'database/demo-media is missing. Run: python demo/scripts/make_demo_media.py'
            );
        }

        $copies = [
            [$source.'/covers', storage_path('app/public/course-thumbnails'), 'demo-'],
            [$source.'/avatars', storage_path('app/public/avatars'), 'demo-'],
            [$source.'/blog', storage_path('app/public/blog-covers'), 'demo-'],
            [$source.'/videos/previews', storage_path('app/private/course-previews'), 'demo-'],
            [$source.'/videos/lessons', storage_path('app/private/lessons-videos'), 'demo-'],
        ];

        foreach ($copies as [$from, $to, $prefix]) {
            File::ensureDirectoryExists($to);

            foreach (File::files($from) as $file) {
                $target = $to.'/'.$prefix.$file->getFilename();
                File::copy($file->getPathname(), $target);
            }
        }

        File::ensureDirectoryExists(storage_path('app/public/site-logos'));
        File::ensureDirectoryExists(storage_path('app/public/site-favicons'));
        File::copy($source.'/site/skillforge-logo.png', storage_path('app/public/site-logos/skillforge-logo.png'));
        File::copy($source.'/site/skillforge-icon.png', storage_path('app/public/site-favicons/skillforge-icon.png'));
    }

    // ---------------------------------------------------------------------
    // Settings and taxonomy
    // ---------------------------------------------------------------------

    private function seedSettings(): void
    {
        General_setting::query()->create([
            'site_name' => 'SkillForge',
            // The storefront renders the logo at 32×32 next to the name, so
            // the square mark is used here; the wide lockup is marketing art.
            'logo' => 'site-favicons/skillforge-icon.png',
            'faveicon' => 'site-favicons/skillforge-icon.png',
            'language' => 'en',
            'currency' => 'USD',
            'instructor_commission_percent' => 20,
            'minimum_payout_amount' => 50,
            'quiz_default_pass_mark' => 70,
            'certificates_enabled' => true,
            'contact_email' => 'hello@skillforge.demo',
            'payout_methods' => [
                ['value' => 'paypal', 'label' => 'PayPal', 'account_label' => 'Your PayPal email address'],
                ['value' => 'wise', 'label' => 'Wise', 'account_label' => 'Your Wise email or account number'],
                ['value' => 'bank_transfer', 'label' => 'Bank transfer', 'account_label' => 'Account holder and IBAN / account number'],
            ],
            'stripe_enabled' => false,
            'paypal_enabled' => false,
            'mollie_enabled' => false,
            'razorpay_enabled' => false,
            'google_enabled' => false,
            's3_enabled' => false,
            'lesson_video_disk' => 'private',
            'video_serving_mode' => 'proxy',
        ]);
    }

    /**
     * @return array<string, Category>
     */
    private function seedCategories(): array
    {
        $parents = [
            'development' => ['Development', 'Programming, APIs and everything you need to ship software.'],
            'design' => ['Design', 'Interfaces, brands and the craft of making things feel effortless.'],
            'data-ai' => ['Data & AI', 'Turn data into decisions and build with modern AI tools.'],
            'business' => ['Business', 'Product, operations and the commercial side of the work.'],
            'marketing' => ['Marketing', 'Reach the right people and measure what actually converts.'],
            'photography' => ['Photography', 'Light, composition and images that hold up on the web.'],
        ];

        $map = [];
        foreach ($parents as $slug => [$name, $description]) {
            $map[$slug] = Category::query()->create([
                'name' => $name,
                'slug' => $slug,
                'description' => $description,
            ]);
        }

        $children = [
            ['web-development', 'Web Development', 'development', 'Build for the browser, from the first route to production.'],
            ['mobile-development', 'Mobile Development', 'development', 'Apps that feel native on every device.'],
            ['ui-ux-design', 'UI/UX Design', 'design', 'Research, wireframes, prototypes and design systems.'],
            ['graphic-design', 'Graphic Design', 'design', 'Type, layout and visual identity.'],
            ['data-analytics', 'Data Analytics', 'data-ai', 'SQL, Python and dashboards that answer real questions.'],
            ['machine-learning', 'Machine Learning', 'data-ai', 'Models, evaluation and shipping AI features.'],
            ['product-management', 'Product Management', 'business', 'Discovery, roadmaps and shipping with a team.'],
            ['digital-marketing', 'Digital Marketing', 'marketing', 'Campaigns, funnels and content that compounds.'],
            ['photography-craft', 'Photography', 'photography', 'Cameras, light and post-processing.'],
        ];

        foreach ($children as [$slug, $name, $parent, $description]) {
            $map[$slug] = Category::query()->create([
                'parent_id' => $map[$parent]->id,
                'name' => $name,
                'slug' => $slug,
                'description' => $description,
            ]);
        }

        return $map;
    }

    // ---------------------------------------------------------------------
    // Accounts
    // ---------------------------------------------------------------------

    private function seedUsers(): void
    {
        $this->users['ava'] = $this->createUser(
            'Ava Mitchell',
            self::ADMIN_EMAIL,
            'admin',
            'ava',
            'Platform administrator'
        );

        $instructors = [
            ['marcus', 'Marcus Reed', self::INSTRUCTOR_EMAIL, 'Full-stack engineer & educator', 'I have spent twelve years building products at agencies and startups, and now I teach the part most courses skip: how the pieces fit together once real users show up. My courses are project-first — you leave with something running, not a folder of notes.'],
            ['sarah', 'Sarah Chen', 'sarah@skillforge.demo', 'Product designer', 'I design interfaces for fintech and developer tools. My teaching focuses on the decisions behind a screen: what to remove, what to make obvious, and how to test an idea before polishing it.'],
            ['priya', 'Priya Nair', 'priya@skillforge.demo', 'Data lead', 'I build analytics teams and the pipelines behind them. I teach SQL and Python the way they are used at work — starting from a messy question, not a clean dataset.'],
            ['daniel', 'Daniel Kim', 'daniel@skillforge.demo', 'Product & growth lead', 'I have launched products in three markets and learned that distribution is a product feature. My courses cover positioning, funnels and the small experiments that compound.'],
        ];

        foreach ($instructors as [$key, $name, $email, $expertise, $bio]) {
            $this->users[$key] = $this->createUser($name, $email, 'instructor', $key, $expertise);

            Instructors_profile::query()->create([
                'user_id' => $this->users[$key]->id,
                'bio' => $bio,
                'status' => 'active',
                'expertise' => $expertise,
                'social_links' => json_encode([
                    'website' => 'https://skillforge.demo/'.$key,
                    'twitter' => 'https://x.com/skillforge',
                    'linkedin' => 'https://linkedin.com/company/skillforge',
                ]),
                'rating' => $key === 'marcus' ? 4.9 : 4.8,
            ]);
        }

        // A course creator without a public instructor profile. Her course is
        // the pending submission in the admin queue, so it must not appear on
        // the public instructors page.
        $this->users['elena'] = $this->createUser(
            'Elena Fischer',
            'elena@skillforge.demo',
            'instructor',
            null,
            'TypeScript course creator'
        );

        $students = [
            ['jordan', 'Jordan Blake', self::STUDENT_EMAIL, 'jordan', 'Product analyst'],
            ['emma', 'Emma Wilson', 'emma@skillforge.demo', 'emma', 'Marketing coordinator'],
            ['liam', 'Liam O\'Connor', 'liam@skillforge.demo', 'liam', 'Front-end developer'],
            ['noah', 'Noah Patel', 'noah@skillforge.demo', 'noah', 'Operations manager'],
            ['maya', 'Maya Thompson', 'maya@skillforge.demo', 'maya', 'UX researcher'],
            ['alex', 'Alex Rivera', 'alex@skillforge.demo', 'alex', 'Data analyst'],
            ['sofia', 'Sofia Rossi', 'sofia@skillforge.demo', 'sofia', 'Freelance designer'],
            ['ethan', 'Ethan Brooks', 'ethan@skillforge.demo', 'ethan', 'Backend developer'],
            ['hana', 'Hana Suzuki', 'hana@skillforge.demo', 'hana', 'Content strategist'],
            ['owen', 'Owen Clarke', 'owen@skillforge.demo', 'owen', 'Photographer'],
            ['chloe', 'Chloe Dubois', 'chloe@skillforge.demo', 'chloe', 'Product manager'],
        ];

        foreach ($students as [$key, $name, $email, $avatar, $headline]) {
            $this->users[$key] = $this->createUser($name, $email, 'student', $avatar, $headline);
        }

        // Extra students give the catalogue realistic enrollment counts. They
        // intentionally have no avatar, so the storefront uses its initials
        // fallback instead of showing the same photo twice.
        $extras = [
            'Isabella Grant', 'Mateo Silva', 'Amara Okafor', 'Lucas Meyer',
            'Nina Petrova', 'Sam Carter', 'Leila Haddad', 'Jonas Weber',
        ];

        foreach ($extras as $index => $name) {
            $key = 'student'.($index + 12);
            $this->users[$key] = $this->createUser(
                $name,
                Str::slug($name, '.').'@example.com',
                'student',
                null,
                'Demo learner'
            );
        }
    }

    private function createUser(string $name, string $email, string $role, ?string $avatar, string $headline): User
    {
        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $this->passwordHash,
            'country_code' => 'US',
            'phone' => null,
        ]);

        $user->forceFill([
            'role' => $role,
            'status' => 1,
            'email_verified_at' => now()->subMonths(4),
            'avatar' => $avatar ? 'avatars/demo-'.$avatar.'.jpg' : null,
        ])->save();

        // Kept as a normal property for future use in this seeder; the bio
        // headline is not part of the users table in v1.
        $user->setAttribute('demo_headline', $headline);

        return $user;
    }

    private function seedCoupons(): void
    {
        Coupon::query()->create([
            'code' => 'LAUNCH20',
            'title' => 'Launch week — 20% off',
            'description' => 'A demo coupon. Checkout is disabled in the public demo.',
            'type' => 'percent',
            'amount' => 20,
            'usage_limit' => 500,
            'used_count' => 34,
            'min_order_amount' => 0,
            'start_date' => now()->subDays(20),
            'end_date' => now()->addDays(60),
            'is_active' => true,
            'is_first_order' => false,
        ]);

        Coupon::query()->create([
            'code' => 'WELCOME10',
            'title' => 'Welcome — $10 off',
            'description' => 'First purchase only. Demo data, no real payments are taken.',
            'type' => 'fixed',
            'amount' => 10,
            'usage_limit' => 1000,
            'used_count' => 12,
            'min_order_amount' => 40,
            'start_date' => now()->subDays(40),
            'end_date' => now()->addDays(120),
            'is_active' => true,
            'is_first_order' => true,
        ]);
    }

    // ---------------------------------------------------------------------
    // Catalogue
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, Category>  $categories
     */
    private function seedCourses(array $categories): void
    {
        $definitions = $this->courseDefinitions();

        foreach ($definitions as $index => $definition) {
            $instructor = $this->users[$definition['instructor']];
            $price = $definition['price'];
            $discount = $definition['discount'];

            $course = Course::query()->create([
                'category_id' => $categories[$definition['category']]->id,
                'instructor_id' => $instructor->id,
                'title' => $definition['title'],
                'short_description' => $definition['short'],
                'slug' => $definition['slug'],
                'thumbnail' => 'course-thumbnails/demo-'.$definition['slug'].'.jpg',
                'description' => $definition['description'],
                'price' => $price,
                'discount_price' => $discount,
                'status' => $definition['status'],
                'approval_status' => Course::APPROVAL_APPROVED,
                'submitted_for_approval_at' => now()->subDays($definition['age'] + 3),
                'reviewed_by' => $this->users['ava']->id,
                'approved_at' => now()->subDays($definition['age'] + 1),
                'level' => $definition['level'],
                'language' => 'English',
                'requirements' => $definition['requirements'],
                'objectives' => $definition['objectives'],
                'tags' => $definition['tags'],
                'currency' => 'USD',
                'preview_video' => 'course-previews/demo-'.$definition['slug'].'.mp4',
                'media_disk' => 'private',
                'rating' => $definition['rating'],
                'is_active' => true,
                'is_featured' => $definition['featured'],
            ]);

            DB::table('courses')->where('id', $course->id)->update([
                'created_at' => now()->subDays($definition['age']),
                'updated_at' => now()->subDays(max(1, $definition['age'] - 2)),
            ]);

            $this->courses[$definition['slug']] = $course->fresh();

            foreach ($definition['sections'] as $sectionIndex => $sectionDefinition) {
                $section = Section::query()->create([
                    'course_id' => $course->id,
                    'title' => $sectionDefinition['title'],
                    'sort_order' => $sectionIndex + 1,
                ]);

                foreach ($sectionDefinition['lessons'] as $lessonIndex => $lessonDefinition) {
                    $video = $lessonDefinition['video'];

                    $lesson = Lesson::query()->create([
                        'section_id' => $section->id,
                        'title' => $lessonDefinition['title'],
                        'description' => $lessonDefinition['description'],
                        'video_url' => $lessonDefinition['course_file']
                            ? 'course-previews/demo-'.$definition['slug'].'.mp4'
                            : 'lessons-videos/demo-'.$video.'.mp4',
                        'media_disk' => 'private',
                        'duration' => $lessonDefinition['duration'],
                        'sort_order' => $lessonIndex + 1,
                        'is_free' => $lessonDefinition['free'],
                        'preview' => $lessonDefinition['free'] || $lessonDefinition['preview'],
                        'is_active' => true,
                    ]);

                    if ($sectionIndex === 0 && $lessonIndex === 0) {
                        $lesson->forceFill([
                            'is_free' => true,
                            'preview' => true,
                        ])->save();
                    }
                }
            }
        }

        // A pending course and a pending edit request give the admin panel
        // real review queues to look at.
        $pending = Course::query()->create([
            'category_id' => $categories['web-development']->id,
            'instructor_id' => $this->users['elena']->id,
            'title' => 'Advanced TypeScript Patterns',
            'short_description' => 'Types that make impossible states impossible.',
            'slug' => 'advanced-typescript-patterns',
            'thumbnail' => 'course-thumbnails/demo-advanced-typescript-patterns.jpg',
            'description' => '<p>Go beyond the basics: generics, discriminated unions, template literal types and the patterns that keep large React codebases honest. This submission is waiting for admin review in the demo.</p>',
            'price' => 94.99,
            'discount_price' => 69.99,
            'status' => 'ongoing',
            'approval_status' => Course::APPROVAL_PENDING,
            'submitted_for_approval_at' => now()->subHours(20),
            'level' => 'advanced',
            'language' => 'English',
            'requirements' => ['Comfortable with TypeScript basics', 'Some React experience'],
            'objectives' => ['Model state with discriminated unions', 'Write reusable generic hooks', 'Keep API types in sync'],
            'tags' => ['TypeScript', 'React', 'Architecture'],
            'currency' => 'USD',
            'preview_video' => 'course-previews/demo-advanced-typescript-patterns.mp4',
            'media_disk' => 'private',
            'rating' => null,
            'is_active' => false,
            'is_featured' => false,
        ]);

        $pending->sections()->create([
            'title' => 'Type-level thinking',
            'sort_order' => 1,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function courseDefinitions(): array
    {
        return [
            [
                'slug' => 'fullstack-react-laravel',
                'title' => 'Full-Stack Web Development with React & Laravel',
                'category' => 'web-development',
                'instructor' => 'marcus',
                'price' => 129.99,
                'discount' => 89.99,
                'level' => 'intermediate',
                'status' => 'ongoing',
                'featured' => true,
                'rating' => 4.9,
                'age' => 34,
                'short' => 'Build and ship a production app with a typed API, React 19 and MySQL.',
                'description' => '<p>This is the course I wish existed when I moved from tutorials to real projects. We build a complete learning platform together: authentication, a typed API, an admin panel, payments and deployment.</p><p>Every section ends with a working checkpoint, so you always know what “done” looks like. The final project is the same one running this demo.</p><ul><li>Design the database and API before writing UI code</li><li>Keep types honest from the database to the browser</li><li>Ship with a repeatable deploy and a rollback plan</li></ul>',
                'objectives' => ['Build a Laravel API with real authorization', 'Connect a React frontend with a typed data layer', 'Handle payments and webhooks safely', 'Deploy and monitor a full-stack app'],
                'requirements' => ['Basic PHP or JavaScript', 'Comfort with the terminal', 'A laptop that can run Docker'],
                'tags' => ['Laravel', 'React', 'MySQL', 'Full-stack'],
                'sections' => [
                    [
                        'title' => 'Foundations',
                        'lessons' => [
                            ['title' => 'Setting up the workspace', 'description' => 'Install PHP, Composer and Node, then run the project locally.', 'video' => 'fullstack-01', 'duration' => 742, 'free' => true, 'preview' => false, 'course_file' => false],
                            ['title' => 'Understanding the request lifecycle', 'description' => 'Follow a request from the browser to the controller and back.', 'video' => 'fullstack-01', 'duration' => 618, 'free' => false, 'preview' => true, 'course_file' => false],
                            ['title' => 'Your first API route', 'description' => 'Create, validate and test a JSON endpoint.', 'video' => 'fullstack-02', 'duration' => 836, 'free' => false, 'preview' => false, 'course_file' => false],
                        ],
                    ],
                    [
                        'title' => 'The Laravel API',
                        'lessons' => [
                            ['title' => 'Designing the API contract', 'description' => 'Name resources and choose response shapes before coding.', 'video' => 'fullstack-02', 'duration' => 905, 'free' => false, 'preview' => false, 'course_file' => false],
                            ['title' => 'Models, migrations and seeders', 'description' => 'A schema you can reset and a seed you can trust.', 'video' => 'fullstack-02', 'duration' => 1120, 'free' => false, 'preview' => false, 'course_file' => false],
                            ['title' => 'Validation and useful errors', 'description' => 'Return errors the frontend can actually display.', 'video' => 'fullstack-03', 'duration' => 790, 'free' => false, 'preview' => false, 'course_file' => false],
                        ],
                    ],
                    [
                        'title' => 'The React frontend',
                        'lessons' => [
                            ['title' => 'Building the React data layer', 'description' => 'A small API client and query cache instead of scattered effects.', 'video' => 'fullstack-03', 'duration' => 1024, 'free' => false, 'preview' => false, 'course_file' => false],
                            ['title' => 'Auth, guards and session state', 'description' => 'Keep signed-in state consistent across routes.', 'video' => 'fullstack-03', 'duration' => 866, 'free' => false, 'preview' => false, 'course_file' => false],
                            ['title' => 'Checkout flow end to end', 'description' => 'From cart to paid enrollment without duplicate charges.', 'video' => 'fullstack-04', 'duration' => 1210, 'free' => false, 'preview' => false, 'course_file' => false],
                        ],
                    ],
                    [
                        'title' => 'Ship it',
                        'lessons' => [
                            ['title' => 'Testing the critical paths', 'description' => 'Cover the flows that cost money when they break.', 'video' => 'fullstack-04', 'duration' => 948, 'free' => false, 'preview' => false, 'course_file' => false],
                            ['title' => 'Deploying and monitoring', 'description' => 'Migrations, health checks and a calm first deploy.', 'video' => 'fullstack-04', 'duration' => 1080, 'free' => false, 'preview' => false, 'course_file' => false],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'ui-ux-foundations',
                'title' => 'UI/UX Foundations: Wireframe to Prototype',
                'category' => 'ui-ux-design',
                'instructor' => 'sarah',
                'price' => 79.99,
                'discount' => 49.99,
                'level' => 'beginner',
                'status' => 'completed',
                'featured' => true,
                'rating' => 4.8,
                'age' => 52,
                'short' => 'Design interfaces people understand on the first try — then test them.',
                'description' => '<p>Good interface design is mostly editing. In this course we take a messy product brief, map the flow, sketch low-fidelity screens and turn them into a clickable prototype we can test with five people.</p><p>You will finish with a small design system and a case study you can show in an interview.</p>',
                'objectives' => ['Turn a brief into a testable user flow', 'Sketch and critique wireframes', 'Build a clickable Figma prototype', 'Run a five-person usability test'],
                'requirements' => ['No design experience required', 'A free Figma account'],
                'tags' => ['UI', 'UX', 'Figma', 'Design systems'],
                'sections' => [
                    [
                        'title' => 'Understand the problem',
                        'lessons' => [
                            ['title' => 'From brief to user flow', 'description' => 'Write the problem statement and map the happy path.', 'video' => 'design-01', 'duration' => 680, 'free' => true, 'preview' => false, 'course_file' => false],
                            ['title' => 'Research without a budget', 'description' => 'Five conversations that beat a hundred assumptions.', 'video' => 'design-01', 'duration' => 745, 'free' => false, 'preview' => true, 'course_file' => false],
                        ],
                    ],
                    [
                        'title' => 'Sketch and decide',
                        'lessons' => [
                            ['title' => 'Wireframes that communicate', 'description' => 'Low fidelity, high clarity.', 'video' => 'design-01', 'duration' => 812, 'free' => false, 'preview' => false, 'course_file' => false],
                            ['title' => 'Layout, hierarchy and type', 'description' => 'Make the next action obvious without adding noise.', 'video' => 'design-02', 'duration' => 934, 'free' => false, 'preview' => false, 'course_file' => false],
                        ],
                    ],
                    [
                        'title' => 'Prototype and test',
                        'lessons' => [
                            ['title' => 'Prototyping in Figma', 'description' => 'Build a clickable flow without perfect pixels.', 'video' => 'design-02', 'duration' => 1040, 'free' => false, 'preview' => false, 'course_file' => false],
                            ['title' => 'Running the five-person test', 'description' => 'Ask better questions and record what matters.', 'video' => 'design-02', 'duration' => 872, 'free' => false, 'preview' => false, 'course_file' => false],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'data-analytics-python-sql',
                'title' => 'Data Analytics with Python & SQL',
                'category' => 'data-analytics',
                'instructor' => 'priya',
                'price' => 99.99,
                'discount' => 74.99,
                'level' => 'intermediate',
                'status' => 'ongoing',
                'featured' => true,
                'rating' => 4.7,
                'age' => 21,
                'short' => 'Turn raw tables into decisions with pandas, SQL and clear dashboards.',
                'description' => '<p>Most analytics courses start with a clean CSV. This one starts with a question from a stakeholder and a database that does not cooperate. We write SQL you can explain, use pandas to check the story, and finish with a dashboard that answers the original question.</p>',
                'objectives' => ['Write analytical SQL with confidence', 'Clean and join messy data in pandas', 'Choose the right chart for the question', 'Present findings without overclaiming'],
                'requirements' => ['Basic spreadsheet comfort', 'Python basics help but are not required'],
                'tags' => ['Python', 'SQL', 'pandas', 'Analytics'],
                'sections' => [
                    [
                        'title' => 'Ask a useful question',
                        'lessons' => [
                            ['title' => 'The question behind the dashboard', 'description' => 'Define a metric and the decision it supports.', 'video' => 'data-analytics-python-sql', 'duration' => 710, 'free' => true, 'preview' => false, 'course_file' => true],
                            ['title' => 'SQL joins that do not lie', 'description' => 'Grain, duplication and the join that silently doubles rows.', 'video' => 'data-analytics-python-sql', 'duration' => 930, 'free' => false, 'preview' => true, 'course_file' => true],
                        ],
                    ],
                    [
                        'title' => 'Clean and explore',
                        'lessons' => [
                            ['title' => 'pandas without copy-paste', 'description' => 'A repeatable cleaning script instead of notebook chaos.', 'video' => 'data-analytics-python-sql', 'duration' => 1010, 'free' => false, 'preview' => false, 'course_file' => true],
                            ['title' => 'Finding the signal', 'description' => 'Group, compare and sanity-check before you chart.', 'video' => 'data-analytics-python-sql', 'duration' => 880, 'free' => false, 'preview' => false, 'course_file' => true],
                        ],
                    ],
                    [
                        'title' => 'Communicate the result',
                        'lessons' => [
                            ['title' => 'Charts that answer the question', 'description' => 'Fewer colours, clearer comparisons.', 'video' => 'data-analytics-python-sql', 'duration' => 760, 'free' => false, 'preview' => false, 'course_file' => true],
                            ['title' => 'A one-page decision memo', 'description' => 'The format stakeholders actually read.', 'video' => 'data-analytics-python-sql', 'duration' => 690, 'free' => false, 'preview' => false, 'course_file' => true],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'digital-marketing-that-converts',
                'title' => 'Digital Marketing That Converts',
                'category' => 'digital-marketing',
                'instructor' => 'daniel',
                'price' => 59.99,
                'discount' => 39.99,
                'level' => 'beginner',
                'status' => 'ongoing',
                'featured' => false,
                'rating' => 4.6,
                'age' => 12,
                'short' => 'Positioning, funnels and paid campaigns measured against revenue.',
                'description' => '<p>Traffic is not the goal. This course builds a measurement-first marketing plan: a sharp position, a funnel with one job per step, and small paid experiments you can read after a week.</p>',
                'objectives' => ['Write a positioning statement that filters the wrong buyers', 'Map a funnel to a single conversion goal', 'Run a small paid test with a readable result', 'Measure payback instead of vanity clicks'],
                'requirements' => ['A product, service or side project to practise on'],
                'tags' => ['Marketing', 'Funnels', 'Paid ads', 'Positioning'],
                'sections' => [
                    [
                        'title' => 'Position and offer',
                        'lessons' => [
                            ['title' => 'The sentence that sells', 'description' => 'Who it is for, what it changes, and why now.', 'video' => 'digital-marketing-that-converts', 'duration' => 640, 'free' => true, 'preview' => false, 'course_file' => true],
                            ['title' => 'Pricing without guessing', 'description' => 'Three anchors and one test.', 'video' => 'digital-marketing-that-converts', 'duration' => 780, 'free' => false, 'preview' => true, 'course_file' => true],
                        ],
                    ],
                    [
                        'title' => 'Build the funnel',
                        'lessons' => [
                            ['title' => 'One page, one job', 'description' => 'Remove everything that does not move the visitor forward.', 'video' => 'digital-marketing-that-converts', 'duration' => 830, 'free' => false, 'preview' => false, 'course_file' => true],
                            ['title' => 'Email that earns the next click', 'description' => 'A short sequence with a real reason to exist.', 'video' => 'digital-marketing-that-converts', 'duration' => 720, 'free' => false, 'preview' => false, 'course_file' => true],
                        ],
                    ],
                    [
                        'title' => 'Measure and iterate',
                        'lessons' => [
                            ['title' => 'Your first paid experiment', 'description' => 'Budget, audience, creative and a stop rule.', 'video' => 'digital-marketing-that-converts', 'duration' => 910, 'free' => false, 'preview' => false, 'course_file' => true],
                            ['title' => 'Reading the numbers honestly', 'description' => 'Attribution, payback and the metrics that survive a bad week.', 'video' => 'digital-marketing-that-converts', 'duration' => 860, 'free' => false, 'preview' => false, 'course_file' => true],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'product-management-essentials',
                'title' => 'Product Management Essentials',
                'category' => 'product-management',
                'instructor' => 'daniel',
                'price' => 69.99,
                'discount' => null,
                'level' => 'intermediate',
                'status' => 'ongoing',
                'featured' => false,
                'rating' => 4.7,
                'age' => 18,
                'short' => 'From discovery interviews to a roadmap your team can actually ship.',
                'description' => '<p>Product management is a set of small, repeatable decisions. We practise them: interviewing without leading, writing a one-page spec, choosing what not to build, and keeping a roadmap honest when the quarter gets messy.</p>',
                'objectives' => ['Run discovery interviews that produce evidence', 'Write a spec engineers can estimate', 'Prioritise with a visible rationale', 'Communicate trade-offs to stakeholders'],
                'requirements' => ['No formal PM experience required'],
                'tags' => ['Product', 'Discovery', 'Roadmap', 'Leadership'],
                'sections' => [
                    [
                        'title' => 'Discovery',
                        'lessons' => [
                            ['title' => 'Interviews without leading questions', 'description' => 'Ask about the last time, not the hypothetical future.', 'video' => 'product-management-essentials', 'duration' => 700, 'free' => true, 'preview' => false, 'course_file' => true],
                            ['title' => 'Turning notes into evidence', 'description' => 'Patterns, counter-examples and the decision they support.', 'video' => 'product-management-essentials', 'duration' => 760, 'free' => false, 'preview' => true, 'course_file' => true],
                        ],
                    ],
                    [
                        'title' => 'Define and prioritise',
                        'lessons' => [
                            ['title' => 'The one-page spec', 'description' => 'Problem, constraints, success and non-goals.', 'video' => 'product-management-essentials', 'duration' => 850, 'free' => false, 'preview' => false, 'course_file' => true],
                            ['title' => 'Saying no with a reason', 'description' => 'A prioritisation model the whole team can see.', 'video' => 'product-management-essentials', 'duration' => 790, 'free' => false, 'preview' => false, 'course_file' => true],
                        ],
                    ],
                    [
                        'title' => 'Ship and learn',
                        'lessons' => [
                            ['title' => 'A roadmap that survives contact', 'description' => 'Outcomes over dates, with honest capacity.', 'video' => 'product-management-essentials', 'duration' => 880, 'free' => false, 'preview' => false, 'course_file' => true],
                            ['title' => 'The post-launch review', 'description' => 'What we expected, what happened, what changes now.', 'video' => 'product-management-essentials', 'duration' => 720, 'free' => false, 'preview' => false, 'course_file' => true],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'photography-for-the-web',
                'title' => 'Photography for the Web: Natural Light',
                'category' => 'photography-craft',
                'instructor' => 'sarah',
                'price' => 49.99,
                'discount' => 29.99,
                'level' => 'beginner',
                'status' => 'ongoing',
                'featured' => false,
                'rating' => 4.6,
                'age' => 8,
                'short' => 'Shoot, grade and export images that stay sharp on every screen.',
                'description' => '<p>You do not need a studio to make product photos that look expensive. This course covers window light, simple backgrounds, colour grading and the export settings that keep images sharp on retina screens.</p>',
                'objectives' => ['Read and shape natural light', 'Build a one-window product setup', 'Grade consistently across a set', 'Export images that stay sharp on the web'],
                'requirements' => ['Any camera, including a phone', 'One window and a table'],
                'tags' => ['Photography', 'Lighting', 'Editing', 'Web'],
                'sections' => [
                    [
                        'title' => 'Light first',
                        'lessons' => [
                            ['title' => 'Reading window light', 'description' => 'Direction, softness and the shadow that shapes the product.', 'video' => 'photography-for-the-web', 'duration' => 610, 'free' => true, 'preview' => false, 'course_file' => true],
                            ['title' => 'The one-window setup', 'description' => 'A repeatable tabletop setup with things you already own.', 'video' => 'photography-for-the-web', 'duration' => 740, 'free' => false, 'preview' => true, 'course_file' => true],
                        ],
                    ],
                    [
                        'title' => 'Shoot with intent',
                        'lessons' => [
                            ['title' => 'Composition for small screens', 'description' => 'Cropping for cards, thumbnails and hero images.', 'video' => 'photography-for-the-web', 'duration' => 690, 'free' => false, 'preview' => false, 'course_file' => true],
                            ['title' => 'A consistent set in one session', 'description' => 'Lock the variables and vary the story.', 'video' => 'photography-for-the-web', 'duration' => 820, 'free' => false, 'preview' => false, 'course_file' => true],
                        ],
                    ],
                    [
                        'title' => 'Finish and export',
                        'lessons' => [
                            ['title' => 'Grading without crutches', 'description' => 'White balance, contrast and a restrained colour pass.', 'video' => 'photography-for-the-web', 'duration' => 770, 'free' => false, 'preview' => false, 'course_file' => true],
                            ['title' => 'Export settings for the web', 'description' => 'Sharp, small and correctly profiled every time.', 'video' => 'photography-for-the-web', 'duration' => 580, 'free' => false, 'preview' => false, 'course_file' => true],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'git-github-crash-course',
                'title' => 'Git & GitHub Crash Course',
                'category' => 'web-development',
                'instructor' => 'marcus',
                'price' => 0,
                'discount' => null,
                'level' => 'beginner',
                'status' => 'ongoing',
                'featured' => false,
                'rating' => 4.8,
                'age' => 5,
                'short' => 'Branches, pull requests and releasing without fear.',
                'description' => '<p>A short, practical introduction to the commands you will use every day. We cover the mental model behind branches, how to recover from the three mistakes everyone makes, and a clean pull-request workflow.</p><p>This course is free — use the “Enroll for free” button to try the student flow in the demo.</p>',
                'objectives' => ['Understand commits, branches and remotes', 'Recover from common Git mistakes', 'Open a clean pull request', 'Tag and release a version'],
                'requirements' => ['A terminal and a GitHub account'],
                'tags' => ['Git', 'GitHub', 'Version control'],
                'sections' => [
                    [
                        'title' => 'The mental model',
                        'lessons' => [
                            ['title' => 'Commits are snapshots', 'description' => 'What actually changes when you commit.', 'video' => 'git-github-crash-course', 'duration' => 480, 'free' => true, 'preview' => false, 'course_file' => true],
                            ['title' => 'Branches without fear', 'description' => 'Create, switch and merge with confidence.', 'video' => 'git-github-crash-course', 'duration' => 620, 'free' => false, 'preview' => true, 'course_file' => true],
                        ],
                    ],
                    [
                        'title' => 'Work with a team',
                        'lessons' => [
                            ['title' => 'A clean pull request', 'description' => 'Small commits, a useful description and a review that moves.', 'video' => 'git-github-crash-course', 'duration' => 700, 'free' => false, 'preview' => false, 'course_file' => true],
                            ['title' => 'When things go wrong', 'description' => 'Revert, reset and reflog without panic.', 'video' => 'git-github-crash-course', 'duration' => 650, 'free' => false, 'preview' => false, 'course_file' => true],
                        ],
                    ],
                ],
            ],
        ];
    }

    // ---------------------------------------------------------------------
    // Sales and progress
    // ---------------------------------------------------------------------

    private function seedEnrollmentsAndSales(): void
    {
        $studentKeys = array_values(array_filter(
            array_keys($this->users),
            fn (string $key) => $this->users[$key]->role === 'student'
        ));

        $targets = [
            'fullstack-react-laravel' => 18,
            'ui-ux-foundations' => 16,
            'data-analytics-python-sql' => 14,
            'digital-marketing-that-converts' => 12,
            'product-management-essentials' => 11,
            'photography-for-the-web' => 13,
            'git-github-crash-course' => 19,
        ];

        $progressMap = [
            'fullstack-react-laravel' => 45,
            'ui-ux-foundations' => 100,
            'data-analytics-python-sql' => 8,
            'git-github-crash-course' => 60,
        ];

        foreach ($this->courses as $slug => $course) {
            if ($course->approval_status !== Course::APPROVAL_APPROVED) {
                continue;
            }

            $target = $targets[$slug] ?? 10;
            $students = [];

            // The three demo profiles always have a lived-in account.
            if (in_array($slug, ['fullstack-react-laravel', 'ui-ux-foundations', 'data-analytics-python-sql', 'git-github-crash-course'], true)) {
                $students[] = $this->users['jordan'];
            }

            foreach ($studentKeys as $key) {
                if (count($students) >= $target) {
                    break;
                }
                if ($this->users[$key]->id !== $this->users['jordan']->id) {
                    $students[] = $this->users[$key];
                }
            }

            foreach ($students as $index => $student) {
                $isDemoStudent = $student->id === $this->users['jordan']->id;

                if ($isDemoStudent) {
                    $progress = $progressMap[$slug] ?? 0;
                } else {
                    $progress = [0, 12, 25, 38, 54, 67, 82, 100][($index + strlen($slug)) % 8];
                }

                $status = $progress >= 100 ? 'completed' : 'active';
                $finalPrice = (float) ($course->discount_price ?? $course->price);

                // Enough sales across the last week for the instructor charts,
                // while the rest of the history fills the 30/90-day views.
                $createdAt = now()
                    ->subDays(($index * 3 + strlen($slug)) % 44)
                    ->subHours(($index * 7) % 20);

                if ($index < 3) {
                    $createdAt = now()->subHours(4 + $index * 9);
                }

                $payment = null;

                if ($finalPrice > 0) {
                    $order = Order::query()->create([
                        'user_id' => $student->id,
                        'order_number' => 'SF-'.now()->format('Y').'-'.str_pad((string) $this->orderSequence++, 5, '0', STR_PAD_LEFT),
                        'total_amount' => $finalPrice,
                        'discount_amount' => max(0, (float) $course->price - $finalPrice),
                        'coupon_id' => null,
                        'coupon_discount' => 0,
                        'payment_method' => 'online',
                        'status' => 'paid',
                    ]);

                    $payment = Payment::query()->create([
                        'user_id' => $student->id,
                        'order_id' => $order->id,
                        'amount' => $finalPrice,
                        'status' => 'paid',
                        'gateway' => 'stripe',
                        'transaction_id' => 'demo_'.Str::lower(Str::random(18)),
                        'coupon_amount' => 0,
                        'meta' => ['demo' => true, 'mode' => 'seeded'],
                    ]);

                    $commissionPercent = 20.0;

                    $item = OrderItem::query()->create([
                        'order_id' => $order->id,
                        'course_id' => $course->id,
                        'instructor_id' => $course->instructor_id,
                        'title' => $course->title,
                        'price' => $finalPrice,
                        'catalog_price' => $course->price,
                        'course_discount_amount' => max(0, (float) $course->price - $finalPrice),
                        'subtotal_before_coupon' => $finalPrice,
                        'allocated_coupon_discount' => 0,
                        'final_amount' => $finalPrice,
                        'commission_percent' => $commissionPercent,
                        'commission_amount' => round($finalPrice * $commissionPercent / 100, 2),
                        'instructor_net_amount' => round($finalPrice * (100 - $commissionPercent) / 100, 2),
                    ]);

                    InstructorEarning::query()->create([
                        'instructor_id' => $course->instructor_id,
                        'payment_id' => $payment->id,
                        'order_id' => $order->id,
                        'order_item_id' => $item->id,
                        'gross_amount' => $finalPrice,
                        'commission_percent' => $commissionPercent,
                        'commission_amount' => round($finalPrice * $commissionPercent / 100, 2),
                        'net_amount' => round($finalPrice * (100 - $commissionPercent) / 100, 2),
                        'available_amount' => round($finalPrice * (100 - $commissionPercent) / 100, 2),
                        'status' => 'available',
                    ]);

                    DB::table('orders')->where('id', $order->id)->update(['created_at' => $createdAt, 'updated_at' => $createdAt]);
                    DB::table('payments')->where('id', $payment->id)->update(['created_at' => $createdAt, 'updated_at' => $createdAt]);
                    DB::table('order_items')->where('id', $item->id)->update(['created_at' => $createdAt, 'updated_at' => $createdAt]);
                    DB::table('instructor_earnings')->where('payment_id', $payment->id)->update(['created_at' => $createdAt, 'updated_at' => $createdAt]);
                }

                $enrollment = Enrollment::query()->create([
                    'user_id' => $student->id,
                    'course_id' => $course->id,
                    'payment_id' => $payment?->id,
                    'status' => $status,
                    'progress' => $progress,
                ]);

                DB::table('enrollments')->where('id', $enrollment->id)->update([
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);

                if ($isDemoStudent) {
                    $this->seedDemoProgress($course);
                }
            }
        }

        // A pending withdrawal so the instructor and admin payout screens are
        // not empty. It does not allocate specific earnings; the dashboard
        // simply shows it as pending.
        PayoutRequest::query()->create([
            'instructor_id' => $this->users['marcus']->id,
            'amount' => 240.00,
            'currency' => 'usd',
            'status' => 'pending',
            'payment_details' => 'PayPal · marcus@skillforge.demo',
        ]);
    }

    /**
     * Lesson-level progress for the demo student: enough to see a partly
     * finished course, a completed one and a resume button.
     */
    private function seedDemoProgress(Course $course): void
    {
        $student = $this->users['jordan'];
        $lessons = Lesson::query()
            ->whereHas('section', fn ($query) => $query->where('course_id', $course->id))
            ->orderBy('section_id')
            ->orderBy('sort_order')
            ->get();

        if ($lessons->isEmpty()) {
            return;
        }

        $completed = match ($course->slug) {
            'fullstack-react-laravel' => 5,
            'ui-ux-foundations' => $lessons->count(),
            'data-analytics-python-sql' => 0,
            'git-github-crash-course' => 2,
            default => 0,
        };

        foreach ($lessons->values() as $index => $lesson) {
            if ($index < $completed) {
                $status = 'completed';
                $watched = $lesson->duration;
            } elseif ($index === $completed && $course->slug === 'data-analytics-python-sql') {
                $status = 'in_progress';
                $watched = 90;
            } else {
                continue;
            }

            Lesson_progress::query()->create([
                'user_id' => $student->id,
                'course_id' => $course->id,
                'lesson_id' => $lesson->id,
                'status' => $status,
                'watched_seconds' => $watched,
            ]);
        }
    }

    // ---------------------------------------------------------------------
    // Social proof
    // ---------------------------------------------------------------------

    private function seedReviews(): void
    {
        $comments = [
            5 => [
                'Exactly the level of detail I needed. The checkpoints made it easy to know I was on track.',
                'The instructor explains the why, not just the how. I shipped a small version of this at work two weeks later.',
                'Best course I have taken on this topic. Clear, practical and no filler.',
            ],
            4 => [
                'Very solid material. I would have liked one more example in the middle section, but everything else was excellent.',
                'Great pacing and useful resources. A couple of lessons assume a little more setup than I had.',
            ],
        ];

        $studentKeys = ['emma', 'liam', 'noah', 'maya', 'alex', 'sofia', 'ethan', 'hana', 'owen', 'chloe'];

        foreach ($this->courses as $course) {
            $instructor = User::query()->find($course->instructor_id) ?? $this->users['marcus'];

            for ($i = 0; $i < 3; $i++) {
                $key = $studentKeys[($i + strlen($course->slug)) % count($studentKeys)];
                $rating = $i === 2 ? 4 : 5;

                $review = Review::query()->create([
                    'user_id' => $this->users[$key]->id,
                    'course_id' => $course->id,
                    'rating' => $rating,
                    'comment' => $comments[$rating][$i % count($comments[$rating])],
                ]);

                DB::table('reviews')->where('id', $review->id)->update([
                    'created_at' => now()->subDays(3 + $i * 6 + (strlen($course->slug) % 5)),
                    'updated_at' => now()->subDays(3 + $i * 6 + (strlen($course->slug) % 5)),
                ]);

                if ($i === 0) {
                    Review::query()->create([
                        'user_id' => $instructor->id,
                        'course_id' => $course->id,
                        'parent_id' => $review->id,
                        'rating' => null,
                        'comment' => 'Thank you for the detailed feedback — glad the checkpoints helped. If anything in the middle section is still unclear, reply here and I will add a note.',
                    ]);
                }
            }
        }
    }

    private function seedQuiz(): void
    {
        $course = $this->courses['fullstack-react-laravel'];

        $quiz = Quiz::query()->create([
            'course_id' => $course->id,
            'title' => 'Full-Stack Final Quiz',
            'pass_mark' => 70,
            'max_attempts' => 3,
            'is_active' => true,
        ]);

        $questions = [
            [
                'question' => 'Where should authorization for a private lesson video be checked?',
                'explanation' => 'The server must verify enrollment on every request; hiding the URL in the browser is not access control.',
                'options' => [
                    ['Only in the React component that renders the player', false],
                    ['On the server before streaming the file', true],
                    ['In the browser by checking localStorage', false],
                    ['It is safe because the file path is random', false],
                ],
            ],
            [
                'question' => 'What is the main reason to use a database transaction when finalizing a payment?',
                'explanation' => 'The payment, order and enrollment must all succeed or all roll back together.',
                'options' => [
                    ['It makes the page load faster', false],
                    ['It keeps the related writes atomic', true],
                    ['It encrypts the payment details', false],
                    ['It replaces the need for webhooks', false],
                ],
            ],
            [
                'question' => 'A migration adds a NOT NULL column to a table with existing rows. What should you do first?',
                'explanation' => 'Add the column as nullable (or with a default), backfill it, then enforce NOT NULL in a later step.',
                'options' => [
                    ['Drop the table and recreate it', false],
                    ['Add it nullable, backfill, then tighten the constraint', true],
                    ['Disable foreign key checks', false],
                    ['Run the migration twice', false],
                ],
            ],
            [
                'question' => 'Which response best communicates a validation failure to a React form?',
                'explanation' => 'A 422 response with field-level messages lets the form show each error next to its input.',
                'options' => [
                    ['200 with an empty body', false],
                    ['302 redirect to the home page', false],
                    ['422 with field-level error messages', true],
                    ['500 with a stack trace', false],
                ],
            ],
        ];

        foreach ($questions as $index => $definition) {
            $question = QuizQuestion::query()->create([
                'quiz_id' => $quiz->id,
                'question' => $definition['question'],
                'explanation' => $definition['explanation'],
                'points' => 1,
                'sort_order' => $index + 1,
            ]);

            foreach ($definition['options'] as $optionIndex => [$label, $correct]) {
                QuizOption::query()->create([
                    'question_id' => $question->id,
                    'option_text' => $label,
                    'is_correct' => $correct,
                    'sort_order' => $optionIndex + 1,
                ]);
            }
        }
    }

    private function seedCertificate(): void
    {
        $course = $this->courses['ui-ux-foundations'];
        $student = $this->users['jordan'];

        Certificate::query()->create([
            'code' => Str::uuid()->toString(),
            'serial' => 'CERT-2026-000148',
            'user_id' => $student->id,
            'course_id' => $course->id,
            'snapshot' => [
                'student_name' => $student->name,
                'student_email' => $student->email,
                'course_title' => $course->title,
                'instructor_name' => $this->users['sarah']->name,
                'site_name' => 'SkillForge',
                'issued_at' => now()->subDays(11)->toIso8601String(),
            ],
            'issued_at' => now()->subDays(11),
        ]);
    }

    private function seedBlog(): void
    {
        $posts = [
            [
                'title' => 'How to Learn Faster Without Burning Out',
                'slug' => 'how-to-learn-faster',
                'excerpt' => 'Short sessions, one project and a rule for when to stop reading and start building.',
                'content' => '<p>Most people do not need more course hours. They need a smaller loop: read a little, build a little, and check the result against something real.</p><h2>Pick one project and keep it boring</h2><p>A single project you understand beats five half-finished experiments. Choose something you would use, keep the scope small and let the course fill in the missing pieces as you go.</p><ul><li>Twenty-five minutes of focused practice beats a passive two-hour video.</li><li>Write down the question you cannot answer before you start.</li><li>Finish the session at a point where the next step is obvious.</li></ul><h2>Stop before you are empty</h2><p>Ending while you still have one clear next step makes it much easier to come back tomorrow. That is the whole trick.</p>',
                'age' => 6,
            ],
            [
                'title' => 'The Portfolio Project That Gets You Hired',
                'slug' => 'portfolio-that-gets-hired',
                'excerpt' => 'What hiring managers actually look at, and the three details that make a project credible.',
                'content' => '<p>A portfolio is not a gallery of screenshots. It is evidence that you can make decisions under constraints. One project told well is worth more than ten thumbnails.</p><h2>Show the constraint</h2><p>What was the deadline, the budget or the technical limitation? A project with a real constraint gives the reviewer something to evaluate.</p><h2>Show the decision</h2><p>Explain one trade-off you made and what you gave up. This is the part interviews are built on.</p><h2>Show the result</h2><p>A live link, a short demo video or a measurable outcome. If it cannot be opened, it is hard to trust.</p>',
                'age' => 14,
            ],
            [
                'title' => 'Using AI Tools Without Losing Your Voice',
                'slug' => 'ai-tools-for-teachers',
                'excerpt' => 'A practical workflow for outlines, exercises and feedback that keeps the teaching yours.',
                'content' => '<p>AI is useful for the parts of teaching that are repetitive: outlines, variations of an exercise and a first pass at feedback. It is a poor substitute for the judgement that makes a lesson land.</p><h2>Use it before the lesson, not during it</h2><p>Generate options, then choose. The value is in the editing, and the editing is where your expertise shows.</p><h2>Keep examples grounded</h2><p>Replace generic examples with one from your own work. Students can tell the difference immediately.</p><h2>Never paste private student data</h2><p>Anonymise or synthesise examples. This is a hard rule, not a preference.</p>',
                'age' => 3,
            ],
        ];

        foreach ($posts as $post) {
            BlogPost::query()->create([
                'author_id' => $this->users['ava']->id,
                'title' => $post['title'],
                'slug' => $post['slug'],
                'excerpt' => $post['excerpt'],
                'content' => $post['content'],
                'cover_image' => 'blog-covers/demo-'.$post['slug'].'.jpg',
                'status' => BlogPost::STATUS_PUBLISHED,
                'published_at' => now()->subDays($post['age']),
            ]);
        }
    }

    private function seedInstructorExtras(): void
    {
        // An application in the admin queue, submitted by a demo student.
        InstructorApplication::query()->create([
            'user_id' => $this->users['noah']->id,
            'bio' => 'I run operations for a small logistics company and have been teaching our internal Excel and reporting workflows for three years.',
            'expertise' => 'Operations, spreadsheets and reporting',
            'social_links' => ['linkedin' => 'https://linkedin.com/in/demo-noah'],
            'status' => 'pending',
        ]);

        // Wishlist and cart give the student account non-empty screens.
        foreach (['data-analytics-python-sql', 'photography-for-the-web'] as $slug) {
            Wishlist::query()->create([
                'user_id' => $this->users['jordan']->id,
                'course_id' => $this->courses[$slug]->id,
            ]);
        }

        $cartCourse = $this->courses['product-management-essentials'];
        Cart_item::query()->create([
            'user_id' => $this->users['jordan']->id,
            'course_id' => $cartCourse->id,
            'quantity' => 1,
            'price' => $cartCourse->price,
            'discount_price' => $cartCourse->discount_price,
            'final_price' => $cartCourse->discount_price ?? $cartCourse->price,
        ]);
    }

    private function seedSupport(): void
    {
        $ticket = SupportTicket::query()->create([
            'user_id' => $this->users['jordan']->id,
            'subject' => 'Certificate name spelling',
            'status' => 'open',
            'priority' => 'normal',
        ]);

        SupportTicketMessage::query()->create([
            'ticket_id' => $ticket->id,
            'sender_id' => $this->users['jordan']->id,
            'body' => 'Hi! My certificate shows “Jordon” instead of “Jordan”. Can this be corrected?',
        ]);

        SupportTicketMessage::query()->create([
            'ticket_id' => $ticket->id,
            'sender_id' => $this->users['ava']->id,
            'body' => 'Thanks for flagging it — I have corrected the profile and reissued the certificate. The old link now points to the updated version.',
        ]);

        $closed = SupportTicket::query()->create([
            'user_id' => $this->users['emma']->id,
            'subject' => 'Can I switch cohorts?',
            'status' => 'closed',
            'priority' => 'low',
        ]);

        SupportTicketMessage::query()->create([
            'ticket_id' => $closed->id,
            'sender_id' => $this->users['emma']->id,
            'body' => 'I started the marketing course last week. Is it possible to move to next month’s group?',
        ]);

        SupportTicketMessage::query()->create([
            'ticket_id' => $closed->id,
            'sender_id' => $this->users['ava']->id,
            'body' => 'Done — your enrollment has been moved and the new dates are in your dashboard. Nothing else changes.',
        ]);

        AdminNotification::query()->create([
            'user_id' => $this->users['ava']->id,
            'title' => 'New course waiting for review',
            'body' => 'Elena Fischer submitted “Advanced TypeScript Patterns” and it is waiting for approval.',
            'type' => 'info',
        ]);

        AdminNotification::query()->create([
            'user_id' => $this->users['ava']->id,
            'title' => 'Payout request received',
            'body' => 'Marcus Reed requested a $240.00 withdrawal via PayPal.',
            'type' => 'warning',
        ]);

        AdminNotification::query()->create([
            'user_id' => $this->users['ava']->id,
            'title' => 'Demo mode is read-only',
            'body' => 'Every create, edit and delete action is disabled. The database is reseeded automatically each night.',
            'type' => 'success',
            'read_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------------
    // Storefront content
    // ---------------------------------------------------------------------

    private function seedSiteContent(): void
    {
        $hero = $this->courses['fullstack-react-laravel'];
        $heroTwo = $this->courses['ui-ux-foundations'];

        $rows = [
            [
                'section' => 'hero',
                'title' => 'Learn skills that',
                'highlight' => 'actually ship.',
                'badge' => 'New courses every week',
                'search_placeholder' => 'What do you want to learn?',
                'content' => 'Project-based video courses from working professionals. Buy once, keep access forever — with quizzes, resources and verifiable certificates built in.',
                'hero_course_1_id' => $hero->id,
                'hero_course_2_id' => $heroTwo->id,
                'visible' => true,
            ],
            [
                'section' => 'features_strip',
                'first_title' => 'professional instructors',
                'first_subtitle' => 'learn from people who ship for a living',
                'first_icon' => 'heroicon-c-user-group',
                'second_title' => 'flexible learning',
                'second_subtitle' => 'learn at your own pace, on any device',
                'second_icon' => 'heroicon-c-book-open',
                'third_title' => 'certified courses',
                'third_subtitle' => 'earn certificates you can verify',
                'third_icon' => 'heroicon-c-academic-cap',
                'visible' => true,
            ],
            [
                'section' => 'popular',
                'title' => 'What students are taking this week',
                'content' => 'Ranked by real enrollment activity — not by who paid for placement.',
                'badge' => 'Browse all courses',
                'visible' => true,
            ],
            [
                // The home API reads popular_courses separately; this row
                // keeps the featured bento populated.
                'section' => 'popular_courses',
                'title' => 'Popular right now',
                'content' => 'The courses with the most active learners this month.',
                'badge' => 'View all',
                'visible' => true,
            ],
            [
                'section' => 'latest_courses',
                'title' => 'Latest courses',
                'content' => 'Fresh releases from across the marketplace — updated as new courses pass review.',
                'badge' => 'View all',
                'visible' => true,
            ],
            [
                'section' => 'blog',
                'title' => 'From the blog',
                'content' => 'Guides and notes from the people teaching here — written to be useful after you close the tab.',
                'badge' => 'Read all posts',
                'visible' => true,
            ],
            [
                'section' => 'instructors',
                'title' => 'Learn from people who do the work',
                'content' => 'Every instructor is vetted for real-world experience. They earn on every sale — so the best teachers keep teaching here.',
                'badge' => 'Meet all instructors',
                'visible' => true,
            ],
            [
                'section' => 'call',
                'title' => 'Your next skill is one lesson away.',
                'content' => 'Create an account, pick a course and start learning in under a minute. Certificates and lifetime access are included.',
                'badge' => 'Lifetime access · Certificates included · Learn at your pace',
                'btn_text' => 'Explore courses',
                'btn_link' => '/courses',
                'btn_text_2' => 'Meet the instructors',
                'btn_link_2' => '/instructors',
                'visible' => true,
            ],
        ];

        foreach ($rows as $row) {
            Site_content::query()->create($row);
        }
    }

    private function seedFooterAndLegal(): void
    {
        Footer::query()->create([
            'about' => 'SkillForge is a demo learning marketplace: practical video courses, clear progress and certificates you can verify.',
            'copyright' => 'SkillForge demo. Fictional courses, instructors and payments.',
            'links' => [
                ['label' => 'Courses', 'url' => '/courses'],
                ['label' => 'Instructors', 'url' => '/instructors'],
                ['label' => 'Blog', 'url' => '/blog'],
                ['label' => 'Privacy Policy', 'url' => '/privacy-policy'],
                ['label' => 'Terms of Service', 'url' => '/terms'],
            ],
            'social_links' => [
                ['platform' => 'twitter', 'label' => 'Follow SkillForge on X', 'url' => 'https://x.com/'],
                ['platform' => 'linkedin', 'label' => 'SkillForge on LinkedIn', 'url' => 'https://linkedin.com/'],
                ['platform' => 'youtube', 'label' => 'SkillForge on YouTube', 'url' => 'https://youtube.com/'],
            ],
            'is_active' => true,
        ]);

        LegalPage::query()->create([
            'terms_title' => 'Terms of Service',
            'terms' => '<p><strong>This is a demo.</strong> SkillForge is a fictional product used to demonstrate a learning platform. No real purchases, contracts or accounts are created.</p><h2>Demo accounts</h2><p>The student, instructor and administrator accounts are shared with every visitor. Please do not enter personal information. Any content you create may be removed and all data is reset automatically.</p><h2>Availability</h2><p>The demo is provided as-is, without warranties, and may be taken offline or reset at any time.</p>',
            'privacy_title' => 'Privacy Policy',
            'privacy' => '<p><strong>This is a demo.</strong> Course, order and account data shown here is fictional. The demo stores only the information needed to serve the sample experience.</p><h2>What we store</h2><p>Demo sign-in uses the shared accounts listed on the login page. Activity such as lesson progress is stored temporarily and deleted when the demo resets, normally once a day.</p><h2>Cookies</h2><p>The site uses a session cookie to keep you signed in and a CSRF cookie to protect forms. No advertising or third-party analytics cookies are used in the demo.</p>',
            'banner_title' => 'We value your privacy',
            'banner_body' => 'This demo uses a session cookie to keep you signed in and a security cookie for forms. No advertising or cross-site tracking cookies are used.',
            'banner_accept_label' => 'Accept all',
            'banner_necessary_label' => 'Necessary only',
            'banner_link_label' => 'Privacy policy',
        ]);
    }
}
