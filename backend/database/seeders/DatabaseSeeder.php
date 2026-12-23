<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Author;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(AdminSeeder::class);

        User::firstOrCreate(
            ['phone' => '0900000000'],
            [
                'name' => 'Test User',
                'password' => Hash::make('password'),
                'role' => UserRole::User,
            ]
        );

        $authorData = [
            [
                'name_ar' => 'نجيب محفوظ',
                'name_en' => 'Naguib Mahfouz',
                'bio_ar' => 'روائي مصري حائز على جائزة نوبل في الأدب، ومن أبرز أعلام الأدب العربي الحديث.',
                'bio_en' => 'Egyptian novelist and Nobel Prize laureate in Literature, one of the leading figures of modern Arabic fiction.',
            ],
            [
                'name_ar' => 'أحمد خالد توفيق',
                'name_en' => 'Ahmed Khaled Tawfik',
                'bio_ar' => 'طبيب وروائي مصري، ويُعد من أكثر الكتاب تأثيرًا في الأدب العربي المعاصر.',
                'bio_en' => 'Egyptian physician and novelist, widely regarded as one of the most influential contemporary Arabic writers.',
            ],
            [
                'name_ar' => 'جين أوستن',
                'name_en' => 'Jane Austen',
                'bio_ar' => 'روائية إنجليزية عرفت بأعمالها التي تنقد المجتمع الإنجليزي في أواخر القرن الثامن عشر.',
                'bio_en' => 'English novelist known for her sharp social commentary on late eighteenth-century English society.',
            ],
            [
                'name_ar' => 'جورج أورويل',
                'name_en' => 'George Orwell',
                'bio_ar' => 'كاتب وروائي إنجليزي اشتهر بروايتيه مزرعة الحيوان و1984.',
                'bio_en' => 'English writer and novelist best known for Animal Farm and Nineteen Eighty-Four.',
            ],
            [
                'name_ar' => 'ستيفن هوكينج',
                'name_en' => 'Stephen Hawking',
                'bio_ar' => 'عالم فيزياء نظرية بريطاني شهير بأبحاثه حول الثقوب السوداء وأصل الكون.',
                'bio_en' => 'British theoretical physicist famous for his work on black holes and the origins of the universe.',
            ],
            [
                'name_ar' => 'ابن خلدون',
                'name_en' => 'Ibn Khaldun',
                'bio_ar' => 'مؤرخ وعالم اجتماع عربي، ومؤلف المقدمة التي تعد من أهم كتب الفكر الإنساني.',
                'bio_en' => 'Arab historian and sociologist, author of the Muqaddimah, a foundational work of social thought.',
            ],
            [
                'name_ar' => 'أنطوان دو سانت إكزوبيري',
                'name_en' => 'Antoine de Saint-Exupery',
                'bio_ar' => 'كاتب وطيار فرنسي اشتهر بروايته الفلسفية للأطفال الأمير الصغير.',
                'bio_en' => 'French writer and aviator best known for the philosophical children’s novella The Little Prince.',
            ],
            [
                'name_ar' => 'أفلاطون',
                'name_en' => 'Plato',
                'bio_ar' => 'فيلسوف يوناني قديم وأحد مؤسسي الفلسفة الغربية.',
                'bio_en' => 'Ancient Greek philosopher and one of the founding figures of Western philosophy.',
            ],
        ];

        $authors = [];
        foreach ($authorData as $data) {
            $authors[$data['name_en']] = Author::firstOrCreate(
                ['name_ar' => $data['name_ar'], 'name_en' => $data['name_en']],
                ['bio_ar' => $data['bio_ar'], 'bio_en' => $data['bio_en']]
            );
        }

        $categoryData = [
            ['name_ar' => 'روايات', 'name_en' => 'Novels'],
            ['name_ar' => 'علوم', 'name_en' => 'Science'],
            ['name_ar' => 'تاريخ', 'name_en' => 'History'],
            ['name_ar' => 'فلسفة', 'name_en' => 'Philosophy'],
            ['name_ar' => 'أطفال', 'name_en' => 'Children'],
        ];

        $categories = [];
        foreach ($categoryData as $data) {
            $categories[$data['name_en']] = Category::firstOrCreate(
                ['name_ar' => $data['name_ar'], 'name_en' => $data['name_en']],
                ['is_active' => true]
            );
        }

        $bookData = [
            [
                'name_ar' => 'أولاد حارتنا',
                'name_en' => 'Children of the Alley',
                'author' => 'Naguib Mahfouz',
                'category' => 'Novels',
                'description_ar' => 'رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.',
                'description_en' => 'An allegorical novel following an Egyptian family across several generations.',
                'price' => '45.00',
            ],
            [
                'name_ar' => 'بين القصرين',
                'name_en' => 'Palace Walk',
                'author' => 'Naguib Mahfouz',
                'category' => 'Novels',
                'description_ar' => 'الجزء الأول من ثلاثية القاهرة، ويصور حياة أسرة مصرية تقليدية.',
                'description_en' => 'The first part of the Cairo Trilogy, portraying the life of a traditional Egyptian family.',
                'price' => '50.00',
            ],
            [
                'name_ar' => 'يوتوبيا',
                'name_en' => 'Utopia',
                'author' => 'Ahmed Khaled Tawfik',
                'category' => 'Novels',
                'description_ar' => 'رواية خيال علمي تستشرف مستقبلاً مصرياً منقسماً بين طبقتين.',
                'description_en' => 'A science-fiction novel imagining a future Egypt divided between two social classes.',
                'price' => '35.50',
            ],
            [
                'name_ar' => 'كبرياء وتحامل',
                'name_en' => 'Pride and Prejudice',
                'author' => 'Jane Austen',
                'category' => 'Novels',
                'description_ar' => 'رواية كلاسيكية عن الحب والمجتمع والطبقات في إنجلترا.',
                'description_en' => 'A classic novel about love, society, and class in Regency-era England.',
                'price' => '38.00',
            ],
            [
                'name_ar' => '1984',
                'name_en' => '1984',
                'author' => 'George Orwell',
                'category' => 'Novels',
                'description_ar' => 'رواية ديستوبية عن دولة شمولية تراقب أفرادها وتسيطر على أفكارهم.',
                'description_en' => 'A dystopian novel about a totalitarian state that surveils its citizens and controls their thoughts.',
                'price' => '40.00',
            ],
            [
                'name_ar' => 'مزرعة الحيوان',
                'name_en' => 'Animal Farm',
                'author' => 'George Orwell',
                'category' => 'Novels',
                'description_ar' => 'رواية رمزية تسخر من الأنظمة الشمولية عبر حكاية حيوانات المزرعة.',
                'description_en' => 'An allegorical novella satirizing totalitarianism through the story of farm animals.',
                'price' => '30.00',
            ],
            [
                'name_ar' => 'تاريخ موجز للزمن',
                'name_en' => 'A Brief History of Time',
                'author' => 'Stephen Hawking',
                'category' => 'Science',
                'description_ar' => 'كتاب مبسط يشرح نشأة الكون والثقوب السوداء والزمن للمهتمين بالعلوم.',
                'description_en' => 'An accessible book explaining the origins of the universe, black holes, and time.',
                'price' => '55.00',
            ],
            [
                'name_ar' => 'المقدمة',
                'name_en' => 'The Muqaddimah',
                'author' => 'Ibn Khaldun',
                'category' => 'History',
                'description_ar' => 'عمل موسوعي يؤسس لعلم العمران ويدرس قيام الدول وسقوطها.',
                'description_en' => 'An encyclopedic work founding the science of civilization and studying the rise and fall of states.',
                'price' => '60.00',
            ],
            [
                'name_ar' => 'الأمير الصغير',
                'name_en' => 'The Little Prince',
                'author' => 'Antoine de Saint-Exupery',
                'category' => 'Children',
                'description_ar' => 'قصة فلسفية للأطفال عن أمير صغير يسافر بين الكواكب باحثاً عن الصداقة.',
                'description_en' => 'A philosophical children’s story about a little prince travelling between planets in search of friendship.',
                'price' => '25.00',
            ],
            [
                'name_ar' => 'الجمهورية',
                'name_en' => 'The Republic',
                'author' => 'Plato',
                'category' => 'Philosophy',
                'description_ar' => 'حوار فلسفي يناقش العدالة وطبيعة الدولة المثالية والمعرفة.',
                'description_en' => 'A philosophical dialogue examining justice, the ideal state, and knowledge.',
                'price' => '48.00',
            ],
        ];

        $books = [];
        foreach ($bookData as $data) {
            $books[$data['name_en']] = Book::firstOrCreate(
                ['name_ar' => $data['name_ar'], 'name_en' => $data['name_en']],
                [
                    'author_id' => $authors[$data['author']]->id,
                    'category_id' => $categories[$data['category']]->id,
                    'description_ar' => $data['description_ar'],
                    'description_en' => $data['description_en'],
                    'price' => $data['price'],
                    'is_active' => true,
                ]
            );
        }

        $copyAccessionNumbers = [
            'Children of the Alley' => [10001, 10002, 10003],
            'Palace Walk' => [10004, 10005, 10006],
            'Utopia' => [10007, 10008],
            'Pride and Prejudice' => [10009, 10010],
            '1984' => [10011, 10012, 10013],
            'Animal Farm' => [10014, 10015],
            'A Brief History of Time' => [10016, 10017],
            'The Muqaddimah' => [10018, 10019],
            'The Little Prince' => [10020, 10021],
            'The Republic' => [10022, 10023],
        ];

        $copiesByBook = [];
        foreach ($copyAccessionNumbers as $bookNameEn => $accessionNumbers) {
            $book = $books[$bookNameEn];

            foreach ($accessionNumbers as $index => $accessionNumber) {
                $copy = BookCopy::firstOrCreate(
                    ['accession_number' => $accessionNumber],
                    [
                        'book_id' => $book->id,
                        'acquired_date' => now()->subMonths(12 - $index),
                    ]
                );

                $copiesByBook[$book->id][] = $copy->id;
            }
        }

        if ($this->command) {
            $categoryIds = collect($categories);
            $this->command->info('Seeded category_id values: '.$categoryIds->map(
                fn (Category $category) => $category->id.' ('.$category->name_en.')'
            )->implode(', '));

            $bookIds = collect($books);
            $this->command->info('Seeded book_id values: '.$bookIds->map(
                fn (Book $book) => $book->id.' ('.$book->name_en.')'
            )->implode(', '));

            $this->command->info('Seeded book_copy_id values by book_id: '.json_encode($copiesByBook));
        }
    }
}
