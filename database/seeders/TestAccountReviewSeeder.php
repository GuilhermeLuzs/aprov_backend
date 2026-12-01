<?php

namespace Database\Seeders;

use App\Enums\ItemKind;
use App\Enums\ReactionType;
use App\Enums\TagSentiment;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Review;
use App\Models\Tag;
use App\Support\SeedMedia;
use App\Support\TagCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TestAccountReviewSeeder extends Seeder
{
    private const USERNAME = 'mari.cavalcanti';

    private const AGREEMENTS_PER_REVIEW = 7;

    private const TAGS_PER_REVIEW = 2;

    private const PHOTOS_PER_REVIEW = 2;

    private const REVIEWS = [
        [
            'title' => 'Notebook Acer Aspire 5 A515-57-52V8 Intel Core i5 12ª Geração 16GB RAM 512GB SSD Tela 15,6" Full HD',
            'days_ago' => 110,
            'ratings' => [5, 5, 5, 4],
            'comment' => 'Uso para trabalho e edição leve. Liga rápido, aguenta várias abas abertas e a bateria dura uma tarde inteira longe da tomada.',
        ],
        [
            'title' => 'Monitor Acer 27" IPS 165Hz',
            'days_ago' => 95,
            'ratings' => [5, 5, 5, 5],
            'comment' => 'Cores fiéis de fábrica e nenhum pixel morto. Os 165Hz fazem diferença até rolando planilha. Veio bem embalado e com cabo DisplayPort.',
        ],
        [
            'title' => 'Pulseira Acer Health Band com oxímetro',
            'days_ago' => 82,
            'ratings' => [4, 4, 4, 5],
            'comment' => 'Mede batimento e oxigenação bem perto do aparelho da farmácia. A bateria passa de uma semana. Só a pulseira de silicone marca um pouco o braço.',
        ],
        [
            'title' => 'Caldo verde tradicional pote 500ml',
            'days_ago' => 70,
            'ratings' => [5, 5, 5, 4],
            'comment' => 'Caldo encorpado, com couve fininha e linguiça de verdade. Esquenta em cinco minutos e tem gosto de comida feita em casa.',
        ],
        [
            'title' => 'Kit degustação com 4 cafés de 100g',
            'days_ago' => 60,
            'ratings' => [5, 5, 5, 5],
            'comment' => 'Bom para descobrir qual torra combina comigo. Cada pacote vem com a descrição das notas e todos chegaram bem fechados e frescos.',
        ],
        [
            'title' => 'Sérum facial de vitamina C 15% Studio Bhering 30ml',
            'days_ago' => 50,
            'ratings' => [4, 5, 5, 4],
            'comment' => 'Textura leve que seca rápido e não deixa a pele grudando. Depois de um mês as manchas de sol ficaram mais claras.',
        ],
        [
            'title' => 'Limpeza técnica de ar-condicionado split',
            'days_ago' => 34,
            'ratings' => [5, 5, 5, 4],
            'comment' => 'O técnico chegou no horário, protegeu a parede e mostrou a sujeira que saiu do aparelho. O ar voltou a gelar como novo.',
        ],
        [
            'title' => 'Protetor solar facial FPS 60 com cor 50g',
            'days_ago' => 22,
            'ratings' => [4, 5, 5, 4],
            'comment' => 'A cor uniformiza a pele sem pesar e não deixa a cara branca. Segura bem a oleosidade até o fim da tarde.',
        ],
        [
            'title' => 'Tênis casual de lona com solado vulcanizado',
            'days_ago' => 12,
            'ratings' => [4, 4, 5, 4],
            'comment' => 'Confortável desde o primeiro dia, sem machucar o calcanhar. A numeração é exata e a lona aguentou bem a primeira lavagem.',
        ],
        [
            'title' => 'Box com os três volumes da trilogia de ficção científica',
            'days_ago' => 3,
            'ratings' => [5, 5, 5, 5],
            'comment' => 'Edição bonita, com capa dura e caixa resistente. Chegou sem nenhum amassado e a tradução é muito boa.',
        ],
        [
            'title' => 'Lasanha à bolonhesa da Vó Marlene congelada 800g',
            'days_ago' => 40,
            'ratings' => [5, 5, 5, 4],
            'comment' => 'Chegou bem congelada e no horário. O molho é encorpado e a massa não desmancha no forno. Rende fácil para três pessoas.',
        ],
        [
            'title' => 'Brigadeiro gourmet caixa com 12',
            'days_ago' => 28,
            'ratings' => [5, 5, 4, 4],
            'comment' => 'Brigadeiro de chocolate de verdade, nada de massa doce demais. A caixa chegou inteira e todos iguais ao da foto.',
        ],
        [
            'title' => 'Pão de queijo mineiro congelado 1kg',
            'days_ago' => 16,
            'ratings' => [4, 5, 5, 5],
            'comment' => 'Cresce bem na airfryer e fica crocante por fora e macio por dentro. O pacote de 1kg compensa muito pelo preço.',
        ],
        [
            'title' => 'Café especial Bourbon Amarelo torra média 250g',
            'days_ago' => 7,
            'ratings' => [4, 5, 5, 4],
            'comment' => 'Aroma forte assim que abre o pacote, com notas de caramelo. Na prensa francesa ficou equilibrado, sem amargor.',
        ],
    ];

    public function run(): void
    {
        $customer = Customer::query()->where('username', self::USERNAME)->first();

        if (! $customer) {
            return;
        }

        $voters = Customer::query()
            ->whereKeyNot($customer->id)
            ->orderBy('id')
            ->limit(self::AGREEMENTS_PER_REVIEW * 2)
            ->pluck('user_id');
        $tags = Tag::query()->where('sentiment', TagSentiment::Positive)->get();
        $library = require database_path('data/review_media_seed.php');

        DB::transaction(function () use ($customer, $voters, $tags, $library) {
            foreach (self::REVIEWS as $index => $seed) {
                $item = Item::query()->where('title', $seed['title'])->first();
                $photos = $item ? $this->photosFor($library[$item->id] ?? []) : [];

                if (! $item || ($item->kind === ItemKind::Product && $photos === [])) {
                    continue;
                }

                $existing = Review::withTrashed()->where('customer_id', $customer->id)->where('item_id', $item->id)->first();

                if ($existing) {
                    if (! $existing->allMedia()->exists()) {
                        $this->attachPhotos($existing, $photos);
                    }

                    continue;
                }

                $review = $this->seedReview($customer, $item, $seed, $tags, $voters->slice($index % 2 * self::AGREEMENTS_PER_REVIEW, self::AGREEMENTS_PER_REVIEW));
                $this->attachPhotos($review, $photos);
            }
        });
    }

    private function photosFor(array $media): array
    {
        return array_slice(array_values(array_filter($media, fn (array $file) => $file['type'] === 'photo')), 0, self::PHOTOS_PER_REVIEW);
    }

    private function attachPhotos(Review $review, array $photos): void
    {
        foreach ($photos as $position => $photo) {
            $review->allMedia()->create([
                'type' => 'photo',
                'path' => SeedMedia::publish($photo['path']),
                'valid' => true,
                'width' => $photo['width'],
                'height' => $photo['height'],
                'position' => $position,
            ]);
        }
    }

    private function seedReview(Customer $customer, Item $item, array $seed, $tags, $voters): Review
    {
        [$delivery, $quality, $conformity, $value] = $seed['ratings'];
        $moment = now()->subDays($seed['days_ago'])->setTime(19, 30);

        $review = new Review([
            'customer_id' => $customer->id,
            'item_id' => $item->id,
            'delivery_rating' => $delivery,
            'quality_rating' => $quality,
            'conformity_rating' => $conformity,
            'value_rating' => $value,
            'average_rating' => round(($delivery + $quality + $conformity + $value) / 4, 1),
            'comment' => $seed['comment'],
            'would_buy_again' => true,
            'status' => Review::STATUS_PUBLISHED,
        ]);
        $review->created_at = $moment;
        $review->updated_at = $moment;
        $review->save();

        $fitting = $tags
            ->filter(fn (Tag $tag) => TagCatalog::applies($tag, $item->kind->value, $item->categories ?? []))
            ->take(self::TAGS_PER_REVIEW)
            ->pluck('id')
            ->all();
        $review->tags()->sync(TagCatalog::withoutOpposites($fitting, $review));

        DB::table('review_reactions')->insert($voters->map(fn (int $userId) => [
            'user_id' => $userId,
            'review_id' => $review->id,
            'type' => ReactionType::Agree->value,
            'created_at' => $moment,
            'updated_at' => $moment,
        ])->values()->all());

        return $review;
    }
}
