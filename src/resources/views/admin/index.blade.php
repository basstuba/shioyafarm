@extends('layouts.admin.top')

@section('page-title', '管理画面 | Shioya Farm')

{{--
    管理画面のトップページ。レイアウトは layouts/admin/top（サイドメニューなし）。
    リンクは、サイドメニューと共通の App\Support\AdminNav。カードの中は、小見出し（AdminNav の section。AdminNav::sections() でまとめる）で分類する。
    カードは、SP・PCとも上下に並べる（各種一覧が上、作成・登録が下。幅は最大800pxで中央寄せ、高さは中身に合わせる）。カード見出し・小見出し・リンクは左揃えで、行頭を同じ縦の線にそろえる（2026-12-30 のユーザー決定）。
    分類は縦に積み、分類の間は余白と細い線で区切る。
    - SP（md 未満）：リンクは縦1列。行全体が押せて、右端に「＞」の山形アイコンを出す
    - md 以上：リンクは3列の枠に左から横に並べ、4件目からは次の行に折り返す（「＞」は出さない）。全分類と「作成・登録」で列の左端がそろう
    - $lowMaterialCount：残りわずか（在庫数が基準値を下回った）の資材の件数。1件以上のときだけ、カードの上に赤字の案内と資材一覧へのリンクを出す（0件のときは何も出さない）。幅と左右の余白はカードと同じで、文字の左端をそろえる
--}}
@php
    $cards = \App\Support\AdminNav::groups();
@endphp

@section('content')
    @if ($lowMaterialCount > 0)
        <div class="mb-8 w-full max-w-[800px] px-4 lg:px-8 text-base text-danger" role="status">
            <p>残りわずかの資材が {{ $lowMaterialCount }}件 あります。</p>
            <a class="inline-flex min-h-11 items-center underline hover:no-underline focus-visible:no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink" href="{{ route('admin.materials.index') }}">資材一覧を見る</a>
        </div>
    @endif
    <div class="flex w-full max-w-[800px] flex-col gap-8">
        @foreach ($cards as $card)
            <section class="w-full rounded-[20px] bg-white px-4 py-8 shadow-card lg:px-8 lg:py-[43px]">
                <h2 class="text-2xl font-bold {{ $card['titleClass'] }}">{{ $card['title'] }}</h2>
                <nav class="mt-4 lg:mt-[18px]" aria-label="{{ $card['title'] }}">
                    <div class="flex flex-col divide-y divide-line">
                        @foreach (\App\Support\AdminNav::sections($card['links']) as $section)
                            @php($headingId = 'admin-home-section-'.$loop->parent->index.'-'.$loop->index)
                            <div class="py-4 first:pt-0 last:pb-0">
                                @if ($section['title'] !== null)
                                    <h3 class="mb-1 text-base font-bold text-admin-head" id="{{ $headingId }}">{{ $section['title'] }}</h3>
                                @endif
                                <ul class="md:grid md:grid-cols-3 md:gap-x-6" @if ($section['title'] !== null) aria-labelledby="{{ $headingId }}" @endif>
                                    @foreach ($section['links'] as $link)
                                        <li>
                                            <a class="flex min-h-11 items-center justify-between gap-2 text-lg text-ink underline-thick hover:underline focus-visible:underline {{ $card['linkClass'] }}" href="{{ $link['url'] }}">
                                                <span>{{ $link['label'] }}</span>
                                                <svg class="size-5 shrink-0 text-admin-gray md:hidden" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4 6 6-6 6" /></svg>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </nav>
            </section>
        @endforeach
    </div>
@endsection
