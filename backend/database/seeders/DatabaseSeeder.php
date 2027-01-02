<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Author;
use App\Models\Book;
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
                'deposit' => 0,
            ]
        );

        $authorData = [
            [
                'name_ar' => 'نجيب محفوظ',
                'name_en' => 'Naguib Mahfouz',
                'bio_ar' => 'كاتب مصري.',
                'bio_en' => 'Egyptian novelist and Nobel Prize laureate in Literature, one of the leading figures of modern Arabic fiction.',
            ],
            [
                'name_ar' => 'أحمد خالد توفيق',
                'name_en' => 'Ahmed Khaled Tawfik',
                'bio_ar' => 'كاتب مصري.',
                'bio_en' => 'Egyptian physician and novelist, widely regarded as one of the most influential contemporary Arabic writers.',
            ],
            [
                'name_ar' => 'جين أوستن',
                'name_en' => 'Jane Austen',
                'bio_ar' => 'كاتبة إنجليزية.',
                'bio_en' => 'English novelist known for her sharp social commentary on late eighteenth-century English society.',
            ],
            [
                'name_ar' => 'جورج أورويل',
                'name_en' => 'George Orwell',
                'bio_ar' => 'كاتب إنجليزي.',
                'bio_en' => 'English writer and novelist best known for Animal Farm and Nineteen Eighty-Four.',
            ],
            [
                'name_ar' => 'ستيفن هوكينغ',
                'name_en' => 'Stephen Hawking',
                'bio_ar' => 'عالم فيزياء.',
                'bio_en' => 'British theoretical physicist famous for his work on black holes and the origins of the universe.',
            ],
            [
                'name_ar' => 'ابن خلدون',
                'name_en' => 'Ibn Khaldun',
                'bio_ar' => 'مؤرخ وفيلسوف.',
                'bio_en' => 'Arab historian and sociologist, author of the Muqaddimah, a foundational work of social thought.',
            ],
            [
                'name_ar' => 'أنطوان دو سانت إكزوبيري',
                'name_en' => 'Antoine de Saint-Exupery',
                'bio_ar' => 'كاتب فرنسي.',
                'bio_en' => "French writer and aviator best known for the philosophical children's novella The Little Prince.",
            ],
            [
                'name_ar' => 'أفلاطون',
                'name_en' => 'Plato',
                'bio_ar' => 'فيلسوف يوناني.',
                'bio_en' => 'Ancient Greek philosopher and one of the founding figures of Western philosophy.',
            ],
        ];

        $authors = [];
        foreach ($authorData as $data) {
            $authors[$data['name_en']] = Author::updateOrCreate(
                ['name_en' => $data['name_en']],
                $data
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
            $categories[$data['name_en']] = Category::updateOrCreate(
                ['name_en' => $data['name_en']],
                ['name_ar' => $data['name_ar'], 'is_active' => true]
            );
        }

        $bookData = [
            [
                'name_ar' => 'أولاد حارتنا',
                'name_en' => 'Children of the Alley',
                'author' => 'Naguib Mahfouz',
                'category' => 'Novels',
                'description_ar' => 'رواية رمزية.',
                'description_en' => 'An allegorical novel following an Egyptian family across several generations.',
                'price' => '45.00',
                'active_quantity' => 3,
            ],
            [
                'name_ar' => 'بين القصرين',
                'name_en' => 'Palace Walk',
                'author' => 'Naguib Mahfouz',
                'category' => 'Novels',
                'description_ar' => 'الجزء الأول من الثلاثية.',
                'description_en' => 'The first part of the Cairo Trilogy, portraying the life of a traditional Egyptian family.',
                'price' => '50.00',
                'active_quantity' => 4,
            ],
            [
                'name_ar' => 'يوتوبيا',
                'name_en' => 'Utopia',
                'author' => 'Ahmed Khaled Tawfik',
                'category' => 'Novels',
                'description_ar' => 'رواية خيال علمي.',
                'description_en' => 'A science-fiction novel imagining a future Egypt divided between two social classes.',
                'price' => '35.50',
                'active_quantity' => 5,
            ],
            [
                'name_ar' => 'كبرياء وهوى',
                'name_en' => 'Pride and Prejudice',
                'author' => 'Jane Austen',
                'category' => 'Novels',
                'description_ar' => 'رواية كلاسيكية.',
                'description_en' => 'A classic novel about love, society, and class in Regency-era England.',
                'price' => '38.00',
                'active_quantity' => 2,
            ],
            [
                'name_ar' => '1984',
                'name_en' => '1984',
                'author' => 'George Orwell',
                'category' => 'Novels',
                'description_ar' => 'رواية ديستوبية.',
                'description_en' => 'A dystopian novel about a totalitarian state that surveils its citizens and controls their thoughts.',
                'price' => '40.00',
                'active_quantity' => 6,
            ],
            [
                'name_ar' => 'مزرعة الحيوان',
                'name_en' => 'Animal Farm',
                'author' => 'George Orwell',
                'category' => 'Novels',
                'description_ar' => 'رواية رمزية.',
                'description_en' => 'An allegorical novella satirizing totalitarianism through the story of farm animals.',
                'price' => '30.00',
                'active_quantity' => 3,
            ],
            [
                'name_ar' => 'تاريخ موجز للزمن',
                'name_en' => 'A Brief History of Time',
                'author' => 'Stephen Hawking',
                'category' => 'Science',
                'description_ar' => 'كتاب علمي مبسط.',
                'description_en' => 'An accessible book explaining the origins of the universe, black holes, and time.',
                'price' => '55.00',
                'active_quantity' => 2,
            ],
            [
                'name_ar' => 'المقدمة',
                'name_en' => 'The Muqaddimah',
                'author' => 'Ibn Khaldun',
                'category' => 'History',
                'description_ar' => 'عمل تأسيسي في علم العمران.',
                'description_en' => 'An encyclopedic work founding the science of civilization and studying the rise and fall of states.',
                'price' => '60.00',
                'active_quantity' => 2,
            ],
            [
                'name_ar' => 'الأمير الصغير',
                'name_en' => 'The Little Prince',
                'author' => 'Antoine de Saint-Exupery',
                'category' => 'Children',
                'description_ar' => 'قصة فلسفية للأطفال.',
                'description_en' => "A philosophical children's story about a little prince travelling between planets in search of friendship.",
                'price' => '25.00',
                'active_quantity' => 4,
            ],
            [
                'name_ar' => 'الجمهورية',
                'name_en' => 'The Republic',
                'author' => 'Plato',
                'category' => 'Philosophy',
                'description_ar' => 'حوار فلسفي.',
                'description_en' => 'A philosophical dialogue examining justice, the ideal state, and knowledge.',
                'price' => '48.00',
                'active_quantity' => 3,
            ],
        ];

        $books = [];
        foreach ($bookData as $data) {
            $books[$data['name_en']] = Book::updateOrCreate(
                ['name_en' => $data['name_en']],
                [
                    'name_ar' => $data['name_ar'],
                    'author_id' => $authors[$data['author']]->id,
                    'category_id' => $categories[$data['category']]->id,
                    'description_ar' => $data['description_ar'],
                    'description_en' => $data['description_en'],
                    'price' => $data['price'],
                    'active_quantity' => $data['active_quantity'],
                    'borrowed_quantity' => 0,
                    'is_active' => true,
                ]
            );
        }

        if ($this->command) {
            $categoryIds = collect($categories);
            $this->command->info('Seeded category_id values: '.$categoryIds->map(
                fn (Category $category) => $category->id.' ('.$category->name_en.')'
            )->implode(', '));

            $bookIds = collect($books);
            $this->command->info('Seeded book_id values: '.$bookIds->map(
                fn (Book $book) => $book->id.' ('.$book->name_en.', active: '.$book->active_quantity.')'
            )->implode(', '));
        }
    }
}
