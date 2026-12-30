<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * 管理画面のメニューのリンク
 *
 * サイドメニュー（layouts/admin/sidebar）と、管理画面トップのカード（admin/index）で共有する。
 * リンクは route() で書く。active は、そのリンクを表示中とみなすパス（お知らせ一覧は検索・修正ページでも、お知らせ作成は作成ページだけ）。
 * section は、リンクの分類名（なしは null）。同じ分類のリンクは続けて並べる。管理画面トップのカードでは小見出しと区切り線で分け、
 * サイドメニューでは文字を出さず、余白と細い線で分ける（分類名は ul の aria-label）。
 */
class AdminNav
{
    /**
     * トップページのリンク（サイドメニューの先頭）
     *
     * linkClass は、ホバー・フォーカスで出す下線の色（表の見出しと同じ admin-head）。
     *
     * @return array{label: string, url: string, active: list<string>, linkClass: string}
     */
    public static function home(): array
    {
        return ['label' => 'トップページ', 'url' => route('admin.home'), 'active' => ['admin'], 'linkClass' => 'decoration-admin-head'];
    }

    /**
     * リンクのグループ（各種一覧・作成登録）
     *
     * title の色（titleClass）と、リンクの下線の色（linkClass。管理画面トップのカード内のリンクとサイドメニューのリンクで共有）は @theme の色。active は、そのリンクを表示中とみなすパス（Request::is のパターン）。
     *
     * @return list<array{title: string, titleClass: string, linkClass: string, links: list<array{label: string, url: string, active: list<string>, section: string|null}>}>
     */
    public static function groups(): array
    {
        return [
            [
                'title' => '各種一覧',
                'titleClass' => 'text-accent-hover',
                'linkClass' => 'decoration-accent-hover',
                'links' => [
                    ['label' => '注文一覧', 'url' => route('admin.purchase.index'), 'active' => ['admin/purchase', 'admin/purchase/*'], 'section' => '注文・お客様対応'],
                    ['label' => '予約一覧', 'url' => route('admin.reservations.index'), 'active' => ['admin/reservations', 'admin/reservations/*'], 'section' => '注文・お客様対応'],
                    ['label' => 'お問い合わせ一覧', 'url' => route('admin.inquiries.index'), 'active' => ['admin/inquiries', 'admin/inquiries/*'], 'section' => '注文・お客様対応'],
                    ['label' => '掲載商品一覧', 'url' => route('admin.items.index'), 'active' => ['admin/items', 'admin/items/edit/*'], 'section' => '商品・資材'],
                    ['label' => '資材一覧', 'url' => route('admin.materials.index'), 'active' => ['admin/materials'], 'section' => '商品・資材'],
                    ['label' => '会員一覧', 'url' => route('admin.users.index'), 'active' => ['admin/users', 'admin/users/*'], 'section' => '会員・お知らせ'],
                    ['label' => 'お知らせ一覧', 'url' => route('admin.notices.index'), 'active' => ['admin/notices', 'admin/notices/search', 'admin/notices/edit/*'], 'section' => '会員・お知らせ'],
                ],
            ],
            [
                'title' => '作成・登録',
                'titleClass' => 'text-primary-text',
                'linkClass' => 'decoration-primary-text',
                'links' => [
                    ['label' => 'お知らせ作成', 'url' => route('admin.notices.create'), 'active' => ['admin/notices/create'], 'section' => null],
                    ['label' => '掲載商品登録', 'url' => route('admin.items.create'), 'active' => ['admin/items/create'], 'section' => null],
                ],
            ],
        ];
    }

    /**
     * リンクを分類（section）ごとにまとめる（管理画面トップのカードとサイドメニュー用）
     *
     * 並びは links の順のままで、同じ分類が続くリンクを1つにまとめる。分類のないリンクは title が null。
     *
     * @param  list<array{label: string, url: string, active: list<string>, section: string|null}>  $links
     * @return list<array{title: string|null, links: list<array{label: string, url: string, active: list<string>, section: string|null}>}>
     */
    public static function sections(array $links): array
    {
        return collect($links)
            ->chunkWhile(fn (array $link, int $key, Collection $chunk): bool => $chunk->last()['section'] === $link['section'])
            ->map(fn (Collection $chunk): array => ['title' => $chunk->first()['section'], 'links' => array_values($chunk->all())])
            ->values()
            ->all();
    }

    /**
     * 表示中のページのリンクかどうか
     *
     * @param  array{label: string, url: string, active: list<string>}  $link
     */
    public static function isCurrent(array $link): bool
    {
        return request()->is(...$link['active']);
    }
}
