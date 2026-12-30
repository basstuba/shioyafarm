<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminHomeController;
use App\Models\Admin;
use App\Models\Material;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 管理画面トップページ（admin.home）のテスト
 */
class AdminHomeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 管理者としてトップページを開く
     */
    private function openHome(): TestResponse
    {
        $admin = Admin::factory()->create();

        return $this->actingAs($admin, 'admin')->get(route('admin.home'));
    }

    /**
     * ページの本文（HTML）を返す
     */
    private function homeHtml(): string
    {
        return $this->openHome()->assertOk()->getContent();
    }

    /**
     * 本文（HTML）を DOM にする
     */
    private function homeDocument(): HTMLDocument
    {
        return HTMLDocument::createFromString($this->homeHtml(), LIBXML_NOERROR);
    }

    /**
     * 要素の列の文字（前後の空白を除く）
     *
     * @param  iterable<Element>  $elements
     * @return list<string>
     */
    private function texts(iterable $elements): array
    {
        $texts = [];
        foreach ($elements as $element) {
            $texts[] = trim($element->textContent);
        }

        return $texts;
    }

    /**
     * ルートは AdminHomeController::index が受け、管理者の認証が必要
     */
    #[Test]
    public function トップページは_admin_home_controllerのindexが受け管理者の認証を要する(): void
    {
        $route = Route::getRoutes()->getByName('admin.home');

        $this->assertSame(AdminHomeController::class.'@index', $route->getActionName());
        $this->assertContains('auth:admin', $route->gatherMiddleware());
    }

    /**
     * ヘッダー・フッターの文言とビューが表示される
     */
    #[Test]
    public function 管理者にはヘッダーとフッターとタイトルが表示される(): void
    {
        $response = $this->openHome();

        $response->assertOk();
        $response->assertViewIs('admin.index');
        $response->assertSee('<title>管理画面 | Shioya Farm</title>', false);
        $response->assertSeeInOrder([
            '<h1', 'しおや農園直販サイト管理画面',
            'サイトを見る', 'ログアウト',
            '各種一覧', '作成・登録',
            '&copy;Shioya Farm',
        ], false);
        $response->assertSee('storage/image/icon/logout-icon.webp', false);
    }

    /**
     * 「各種一覧」のリンクは注文・予約・お問い合わせ・掲載商品・資材・会員・お知らせの順
     */
    #[Test]
    public function 各種一覧のカードに7つのリンクが順に表示される(): void
    {
        $this->openHome()->assertSeeInOrder([
            '各種一覧',
            '注文一覧', '予約一覧', 'お問い合わせ一覧', '掲載商品一覧', '資材一覧', '会員一覧', 'お知らせ一覧',
            '作成・登録',
        ]);
    }

    /**
     * 「各種一覧」は3つの小見出しで分類し、小見出しと ul は aria-labelledby で結び付く（id は重複しない）
     */
    #[Test]
    public function 各種一覧のリンクは3つの小見出しの下に順に並ぶ(): void
    {
        $document = $this->homeDocument();
        $nav = $document->querySelector('nav[aria-label="各種一覧"]');
        $this->assertNotNull($nav);

        $this->assertSame(['注文・お客様対応', '商品・資材', '会員・お知らせ'], $this->texts($nav->querySelectorAll('h3')));
        $this->assertCount(3, $nav->querySelectorAll('ul'));

        $sections = [];
        foreach ($nav->querySelectorAll('h3') as $heading) {
            $id = $heading->getAttribute('id');
            $this->assertNotEmpty($id);
            $this->assertCount(1, $document->querySelectorAll('[id="'.$id.'"]'), $id);
            $list = $nav->querySelector('ul[aria-labelledby="'.$id.'"]');
            $this->assertNotNull($list, $id);
            $sections[trim($heading->textContent)] = $this->texts($list->querySelectorAll('a'));
        }

        $this->assertSame([
            '注文・お客様対応' => ['注文一覧', '予約一覧', 'お問い合わせ一覧'],
            '商品・資材' => ['掲載商品一覧', '資材一覧'],
            '会員・お知らせ' => ['会員一覧', 'お知らせ一覧'],
        ], $sections);
    }

    /**
     * 「作成・登録」には小見出しを付けない
     */
    #[Test]
    public function 作成登録のカードには小見出しがない(): void
    {
        $nav = $this->homeDocument()->querySelector('nav[aria-label="作成・登録"]');
        $this->assertNotNull($nav);

        $this->assertCount(0, $nav->querySelectorAll('h3'));
        $this->assertCount(0, $nav->querySelectorAll('[aria-labelledby]'));
        $this->assertSame(['お知らせ作成', '掲載商品登録'], $this->texts($nav->querySelectorAll('a')));
    }

    /**
     * 残りわずか（在庫数が基準値を下回った）の資材が1件以上あるとき、カードの上に赤字の件数と資材一覧へのリンクが出る。件数は一覧の「残りわずか」の数と一致する
     */
    #[Test]
    public function 残りわずかの資材があるときは件数と資材一覧へのリンクが出る(): void
    {
        Material::factory()->create(['stock' => 9, 'threshold' => 10]);
        Material::factory()->create(['stock' => 12345, 'threshold' => 20000]);
        Material::factory()->create(['stock' => 10, 'threshold' => 10]);
        Material::factory()->create(['stock' => 0, 'threshold' => 0]);

        $html = $this->homeHtml();

        // カードと同じ最大幅800px・左右の余白の枠で左揃え
        $this->assertStringContainsString('<div class="mb-8 w-full max-w-[800px] px-4 lg:px-8 text-base text-danger" role="status">', $html);
        $this->assertMatchesRegularExpression('#<div class="[^"]*text-danger" role="status">\s*<p>残りわずかの資材が 2件 あります。</p>\s*<a [^>]*href="'.preg_quote(route('admin.materials.index'), '#').'">資材一覧を見る</a>#u', $html);
        // カードより上に出る
        $this->assertLessThan(mb_strpos($html, '各種一覧'), mb_strpos($html, '残りわずかの資材が'));
        // 一覧の「残りわずか」の数と同じ
        $admin = Admin::factory()->create();
        $list = $this->actingAs($admin, 'admin')->get(route('admin.materials.index'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($list, '残りわずか</span>'));
    }

    /**
     * 残りわずかの資材が0件のとき（資材がないときを含む）は、件数もリンクも出ない
     */
    #[Test]
    public function 残りわずかの資材がないときは何も出ない(): void
    {
        $this->assertStringNotContainsString('残りわずか', $this->homeHtml());

        Material::factory()->create(['stock' => 10, 'threshold' => 10]);
        Material::factory()->create(['stock' => 0, 'threshold' => 0]);
        $html = $this->homeHtml();

        $this->assertStringNotContainsString('残りわずか', $html);
        $this->assertStringNotContainsString('資材一覧を見る', $html);
    }

    /**
     * 「作成・登録」のリンクはお知らせ作成・掲載商品登録の順
     */
    #[Test]
    public function 作成登録のカードに2つのリンクが順に表示される(): void
    {
        $this->openHome()->assertSeeInOrder(['作成・登録', 'お知らせ作成', '掲載商品登録', '&copy;Shioya Farm'], false);
    }

    /**
     * 9つのリンクの行き先（画面が未実装のため url() で書いてある。実装時に route() へ置き換える）
     */
    #[Test]
    public function リンク9つの行き先は設計書の_ur_lになっている(): void
    {
        $html = $this->homeHtml();

        $hrefs = [
            '注文一覧' => '/admin/purchase',
            '予約一覧' => '/admin/reservations',
            '会員一覧' => '/admin/users',
            'お問い合わせ一覧' => '/admin/inquiries',
            'お知らせ一覧' => '/admin/notices',
            '掲載商品一覧' => '/admin/items',
            '資材一覧' => '/admin/materials',
            'お知らせ作成' => '/admin/notices/create',
            '掲載商品登録' => '/admin/items/create',
        ];
        foreach ($hrefs as $label => $path) {
            $this->assertMatchesRegularExpression(
                '#<a [^>]*href="'.preg_quote(url($path), '#').'"[^>]*>\s*<span>'.preg_quote($label, '#').'</span>#u',
                $html,
                "「{$label}」のリンクが {$path} を指していない"
            );
        }
        $this->assertSame(9, preg_match_all('#<li[^>]*>\s*<a #', $html));
    }

    /**
     * 「サイトを見る」は別タブで公開サイトのトップを開き、ログアウトの左にあり、文言に「別タブ」を付けない
     */
    #[Test]
    public function サイトを見るは別タブで公開サイトのトップを開きログアウトの左にある(): void
    {
        $html = $this->homeHtml();

        $this->assertMatchesRegularExpression(
            '#<a [^>]*href="'.preg_quote(route('top.index'), '#').'"[^>]*target="_blank"[^>]*rel="noopener"[^>]*>サイトを見る</a>#u',
            $html
        );
        $this->assertLessThan(mb_strpos($html, 'ログアウト</span>'), mb_strpos($html, 'サイトを見る</a>'));
        $this->assertStringNotContainsString('別タブ', $html);
    }

    /**
     * ログアウトはPOSTのフォームで、アイコンと文字が同じボタンの中にある
     */
    #[Test]
    public function ログアウトは_pos_tのフォームでアイコンと文字をまとめて押せる(): void
    {
        $html = $this->homeHtml();

        $this->assertMatchesRegularExpression(
            '#<form action="'.preg_quote(route('admin.logout'), '#').'" method="POST">.*?<button [^>]*type="submit".*?<img [^>]*alt="".*?ログアウト</span>\s*</button>#su',
            $html
        );
        $this->assertStringContainsString('name="_token"', $html);
    }

    /**
     * ログアウト・「サイトを見る」はホバー・フォーカスで緑の下線（ふだんはなし）
     */
    #[Test]
    public function ログアウトとサイトを見るはホバーとフォーカスで緑の下線が出る(): void
    {
        $html = $this->homeHtml();

        $this->assertStringContainsString('underline-accent hover:underline focus-visible:underline', $html);
        $this->assertStringContainsString('underline-accent group-hover:underline group-focus-visible:underline', $html);
    }

    /**
     * カード見出しの色は @theme の既存の色で、見出しごとに違う
     */
    #[Test]
    public function カード見出しの色が各種一覧と作成登録で違う(): void
    {
        $html = $this->homeHtml();

        $this->assertMatchesRegularExpression('#<h2 class="[^"]*text-accent-hover[^"]*">各種一覧</h2>#u', $html);
        $this->assertMatchesRegularExpression('#<h2 class="[^"]*text-primary-text[^"]*">作成・登録</h2>#u', $html);
        // 対比：カード見出しは24pxの太字、小見出しは16pxの太字の濃いグレー
        $this->assertSame(2, preg_match_all('#<h2 class="text-2xl font-bold [^"]*">#u', $html));
        $this->assertSame(3, preg_match_all('#<h3 class="mb-1 text-base font-bold text-admin-head" #u', $html));
        $this->assertStringNotContainsString('[#', $html);
    }

    /**
     * リンクの色はink、下線はホバー・フォーカスのときだけ見出しの色で出る
     */
    #[Test]
    public function リンクの下線はホバーとフォーカスのときだけ見出しの色で出る(): void
    {
        $html = $this->homeHtml();

        preg_match_all('#<li[^>]*>\s*<a class="([^"]*)" href="[^"]*">\s*<span>([^<]*)</span>#u', $html, $matches, PREG_SET_ORDER);
        $this->assertCount(9, $matches);
        foreach ($matches as $i => [, $class, $label]) {
            $decoration = $i < 7 ? 'decoration-accent-hover' : 'decoration-primary-text';
            $this->assertStringContainsString('text-ink', $class, $label);
            $this->assertStringContainsString('underline-thick hover:underline focus-visible:underline', $class, $label);
            $this->assertStringContainsString($decoration, $class, $label);
            // ふだんは下線なし（underline は hover:・focus-visible: の接頭辞つきだけ）
            $this->assertDoesNotMatchRegularExpression('/(?<![:\w-])underline(?![-\w])/', $class, $label);
        }
    }

    /**
     * SP：ヘッダーは縦に2段、カードは上下に縦積み（PCも同じ。最大幅800px・高さは中身に合わせる）、リンクは18px・44px以上。分類は縦に積み、リンクはSPで縦1列・md以上で3列の枠に横並び
     */
    #[Test]
    public function レイアウトはカードも分類も縦に積まれリンクがmd以上で3列の枠に並ぶ(): void
    {
        $html = $this->homeHtml();

        // ヘッダー：SPは flex-col の2段、PCは lg:flex-row の1行で高さ90px
        $this->assertStringContainsString('flex flex-col px-4 py-2 lg:h-[90px] lg:flex-row', $html);
        // 画面が低くてもフッターと重ならない縦積み
        $this->assertStringContainsString('flex min-h-dvh flex-col', $html);
        $this->assertStringContainsString('<main class="flex flex-1 flex-col items-center justify-center', $html);
        // カード：SP・PCとも上下に縦積み（各種一覧が上）。最大幅800pxで中央寄せ、高さは固定せず中身に合わせる（上下の余白は同じ）
        $this->assertStringContainsString('flex w-full max-w-[800px] flex-col gap-8', $html);
        $this->assertSame(2, substr_count($html, 'w-full rounded-[20px] bg-white px-4 py-8 shadow-card lg:px-8 lg:py-[43px]'));
        $this->assertStringNotContainsString('lg:h-100', $html);
        $this->assertStringNotContainsString('lg:flex-row lg:justify-center', $html);
        $this->assertLessThan(mb_strpos($html, '作成・登録'), mb_strpos($html, '各種一覧'));
        // 分類はSP・PCとも縦に積み、分類の間の細い線は md 以上でも出す（3つの分類と「作成・登録」の1つ）
        $this->assertSame(2, substr_count($html, '<div class="flex flex-col divide-y divide-line">'));
        $this->assertSame(4, substr_count($html, '<div class="py-4 first:pt-0 last:pb-0">'));
        // md 以上で分類を横に並べたり、線や余白を消したりしない
        $start = mb_strpos($html, '<main');
        $main = mb_substr($html, $start, mb_strpos($html, '</main>') - $start);
        $this->assertDoesNotMatchRegularExpression('#(?:md|lg):(?:divide-y-0|py-0|col-span-)#', $main);
        // 全分類と「作成・登録」の ul は、同じ3列の枠（SPは縦1列）
        $this->assertSame(4, substr_count($html, '<ul'));
        $this->assertSame(4, substr_count($html, '<ul class="md:grid md:grid-cols-3 md:gap-x-6"'));
        // 「＞」は md 以上で隠す
        $this->assertSame(9, substr_count($html, '<svg class="size-5 shrink-0 text-admin-gray md:hidden"'));
        // リンク：SP・PCとも18px・高さ44px以上（PCだけ16pxにする指定はない）
        $this->assertStringNotContainsString('lg:leading-[19px]', $html);
        $this->assertStringNotContainsString('lg:min-h-0 lg:py-3.5', $html);
        $this->assertSame(9, substr_count($html, '<a class="flex min-h-11 items-center justify-between gap-2 text-lg'));
        // ヘッダーの2つの操作は高さ44px以上で、文字はSPが18px・lg以上が16px
        $this->assertStringContainsString('inline-flex min-h-11 items-center text-lg lg:text-base', $html);
        $this->assertStringContainsString('group flex min-h-11 cursor-pointer items-center gap-2.5 text-lg lg:text-base', $html);
    }

    /**
     * 見出しとリンクは左揃え。「＞」は各リンクの右端のグレーの飾りで、md以上では出さない
     */
    #[Test]
    public function 見出しとリンクは左揃えで山形のアイコンは_spだけに出る(): void
    {
        $main = $this->homeDocument()->querySelector('main > div');
        $this->assertNotNull($main);

        foreach ($main->querySelectorAll('h2, h3, ul, li, a') as $element) {
            $this->assertDoesNotMatchRegularExpression('#(?:^|[\s:])(?:text-center|justify-center)(?:\s|$)#', $element->getAttribute('class') ?? '');
        }

        $links = $main->querySelectorAll('a');
        $this->assertCount(9, $links);
        foreach ($links as $link) {
            $icon = $link->querySelector('span + svg:last-child');
            $this->assertNotNull($icon);
            $this->assertSame('true', $icon->getAttribute('aria-hidden'));
            $classes = explode(' ', $icon->getAttribute('class') ?? '');
            $this->assertContains('md:hidden', $classes);
            $this->assertContains('text-admin-gray', $classes);
        }
    }

    /**
     * 管理画面のトップは公開側のヘッダー・ナビや橙の部品を使わない
     */
    #[Test]
    public function 公開側のヘッダーや橙の部品を使わない(): void
    {
        $html = $this->homeHtml();

        $this->assertStringNotContainsString('送料案内', $html);
        $this->assertStringNotContainsString('bg-primary', $html);
        $this->assertStringNotContainsString('cream', $html);
    }

    /**
     * ログアウトの419で戻ってきたときの案内（status）が、ヘッダーの下・main の外に role="status" で出る。ないときは出ない
     */
    #[Test]
    public function statusの案内はヘッダーの下でmainの外にrole_statusで表示される(): void
    {
        $admin = Admin::factory()->create();

        $html = $this->actingAs($admin, 'admin')
            ->withSession(['status' => 'ページの有効期限が切れました。もう一度ログアウトしてください。'])
            ->get(route('admin.home'))
            ->assertOk()
            ->assertSeeInOrder(['role="status"', 'ページの有効期限が切れました。もう一度ログアウトしてください。', '各種一覧'], false)
            ->getContent();

        // 案内はヘッダーの下・main の外に出る（出ている間、カードはその分下がる）
        $this->assertLessThan(mb_strpos($html, '<main'), mb_strpos($html, 'role="status"'));
        $this->assertGreaterThan(mb_strpos($html, '</header>'), mb_strpos($html, 'role="status"'));

        $this->assertStringContainsString('border border-line-strong bg-surface', $html);
    }

    /**
     * statusがないときは案内の枠を出さない
     */
    #[Test]
    public function statusがないときは案内を表示しない(): void
    {
        $this->openHome()->assertOk()->assertDontSee('role="status"', false);
    }
}
