# 本番用（公開デモ）のイメージ。リポジトリ直下をビルドの文脈にする（compose.prod.yaml から使う）。
#   target app   : PHP-FPM（コードと vendor・ビルド済みのアセットを入れる。root 以外のユーザーで動く）
#   target caddy : Caddy（public/ とビルド済みのアセット・Caddyfile を入れる。HTTPS の終端と静的ファイルの配信）
#   target render: Render（無料の Web サービス）用の1コンテナ。PHP-FPM と Caddy（HTTP だけ）を同じコンテナで動かし、商品画像もイメージに入れる
# アーキテクチャ固有のバイナリは使わない（ARM64・x86_64 のどちらでも、その環境でビルドすれば動く）。
# ビルド文脈から外すもの（環境変数ファイル・node_modules・vendor・tests・storage の中身など）は、リポジトリ直下の .dockerignore に書いてある。

# （target render は、Render が x86_64 のため --platform linux/amd64 を付けて作る。app・caddy はサーバー自身で作るので不要）
#
# ---- Render 用イメージ（target render）の作り方・置き方 ----
# 画像のフリー素材は再配布禁止でリポジトリに無い。手元の保管場所（image/{icon,product,tool}/ を持つディレクトリ）を、
# 追加のビルドコンテキスト demo-assets として渡して、イメージに入れる（渡さないとビルドが止まる）。
#   docker build -f docker/prod/Dockerfile --target render --platform linux/amd64 \
#     --build-context demo-assets=/path/to/assets-master -t <Docker Hub のユーザー名>/shioyafarm-render:<タグ> .
#   docker login && docker push <Docker Hub のユーザー名>/shioyafarm-render:<タグ>
# イメージには画像が入っているため、Docker Hub の「非公開」リポジトリに置く（公開すると素材の再配布になる）。
# Render：New → Web Service → Existing Image で上のイメージを指定する（非公開なので Docker Hub の資格情報を登録する）。
#   プランは Free。Health Check Path は /up。環境変数は docker/prod/render.env.example を見本に、ダッシュボードへ入れる。
#   待ち受けるポートは環境変数 PORT（Render が入れる。既定 10000）。イメージを更新したら、Render で Manual Deploy する。
# 起動のたびに DB を作り直す動作と、プロキシの信頼の考え方は、docker/prod/render-entrypoint.sh・Caddyfile.render・render.env.example に書いてある。
# ローカルでの確認は、--cpus 0.1 --memory 512m -e PORT=10000 を付けて docker run すると、Render と同じ制限になる。
# 注意：Render はデプロイのとき、新しいインスタンスが正常になるまで古いインスタンスで受け付け続ける（ゼロダウンタイムのデプロイ）。
#   新しいインスタンスは起動時に同じ DB を作り直す（DEMO_RESET_ON_BOOT=true）ので、その間（数十秒）、古いインスタンスへのアクセスはエラーになったり、
#   セッション・カートが消えたりする。デモなので許容しているが、利用者が少ない時間にデプロイする。

# ---- アセットのビルド（Vite / Tailwind） ----
# Tailwind が Blade・PHP のクラス名を拾うため、src/ をまるごと入れてからビルドする
FROM node:24.22.1 AS assets
WORKDIR /var/www
COPY src/package.json src/package-lock.json ./
RUN npm ci
COPY src/ ./
RUN npm run build

# ---- PHP の共通の土台（拡張・ユーザー・設定） ----
FROM php:8.4-fpm AS php-base

# コンテナ内のユーザーの UID・GID。ホストの置き場所（STORAGE_PUBLIC_DIR）の所有者に合わせる（Ubuntu の最初のユーザーは 1000）
ARG APP_UID=1000
ARG APP_GID=1000
RUN groupadd -g "${APP_GID}" appuser \
    && useradd -m -u "${APP_UID}" -g "${APP_GID}" appuser

# 拡張：pdo_mysql・gd（freetype/jpeg/webp。商品画像の縮小・WebP化）・zip・bcmath・exif・opcache。PCOV と composer は入れない
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
    zlib1g-dev \
    libzip-dev \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libwebp-dev \
    libpng-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql zip bcmath exif gd opcache \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY docker/prod/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/prod/php-fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf

# root 以外で動かすため、www.conf の user・group（www-data）は使わない（root 以外では無視されて警告が出るため）
RUN sed -i -e 's/^user = /;user = /' -e 's/^group = /;group = /' /usr/local/etc/php-fpm.d/www.conf

# ---- vendor（本番の依存だけ。composer はここだけで、実行用のイメージには入れない） ----
FROM php-base AS vendor
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip git \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www
# アプリのクラスも classmap に入れるため、コードを入れてからインストールする。
# --no-scripts：パッケージの検出（package:discover）はビルドでは行わず、起動後の最初の artisan が行う
COPY src/ ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --no-scripts

# ---- 実行用の PHP-FPM ----
FROM php-base AS app
WORKDIR /var/www
COPY --from=vendor /var/www/ ./
COPY --from=assets /var/www/public/build ./public/build
COPY docker/prod/entrypoint.sh /usr/local/bin/app-entrypoint

# 書き込む場所（storage・bootstrap/cache）だけ appuser のもの。コードは root のもの（実行中に書き換えられない）。
# public/storage は storage/app/public（アップロード画像。ホストの置き場所を重ねる）へのシンボリックリンク
RUN chmod +x /usr/local/bin/app-entrypoint \
    && mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/framework/testing storage/logs bootstrap/cache \
    && chown -R appuser:appuser storage bootstrap/cache \
    && ln -s ../storage/app/public public/storage

USER appuser
EXPOSE 9000
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

# ---- Caddy（HTTPS・静的ファイル・PHP-FPM への中継） ----
# 公式イメージのタグはビルド前に確かめて、必要なら固定し直す
FROM caddy:2.11-alpine AS caddy
COPY docker/prod/Caddyfile /etc/caddy/Caddyfile
# PHP のコードは app 側にあり、Caddy は public/（index.php・ビルド済みのアセット）だけを持つ
COPY --from=assets /var/www/public /var/www/public

# ---- 画像の保管場所（Render 用） ----
# --build-context demo-assets=<ディレクトリ> で渡されると、この（空の）ステージがそのディレクトリに置き換わる。
# 渡さないと空のままなので、render の中の確認でビルドが止まる
FROM scratch AS demo-assets

# ---- Caddy のバイナリ（Render 用。ファイルケーパビリティを外したもの） ----
# 公式イメージの caddy には、1024 未満のポートで待ち受けるためのファイルケーパビリティ（cap_net_bind_service=+ep、
# xattr security.capability）が付いている。これが付いたまま COPY --from で持ってくると、Render のコンテナには
# NET_BIND_SERVICE が無いため、exec が EPERM（Operation not permitted、終了コード126）になって起動できない。
# Render では PORT=10000（1024 以上）で待ち受けるので、このケーパビリティは不要。
# cat で別のファイルに書き出すと xattr は引き継がれない（パッケージを足さず、COPY 済みの層が重複して残ることもない）
FROM caddy:2.11-alpine AS caddy-nocap
RUN cat /usr/bin/caddy > /caddy && chmod 755 /caddy

# ---- Render 用の1コンテナ（PHP-FPM + Caddy。HTTPS は Render が終端する） ----
FROM app AS render
USER root
# Caddy のバイナリ（静的リンクの単一バイナリ。caddy ステージと同じタグ。ケーパビリティは上のステージで外してある）
COPY --from=caddy-nocap /caddy /usr/local/bin/caddy
COPY docker/prod/Caddyfile.render /etc/caddy/Caddyfile
COPY docker/prod/php-fpm.render.conf /usr/local/etc/php-fpm.d/zzz-render.conf
COPY docker/prod/render-entrypoint.sh /usr/local/bin/render-entrypoint
RUN chmod +x /usr/local/bin/render-entrypoint

USER appuser
# 画像を storage/app/public へ（appuser のもの。管理画面からのアップロードも同じ場所に書く）。
# image/ の下に icon・product・tool が1つ以上のファイルつきでそろっていないと、ビルドを止める（画像なしのイメージを黙って作らない）
RUN --mount=type=bind,from=demo-assets,target=/demo-assets \
    set -eu; \
    for dir in icon product tool; do \
        if [ -z "$(find "/demo-assets/image/$dir" -type f 2>/dev/null | head -n 1)" ]; then \
            echo "画像がありません：/demo-assets/image/$dir。--build-context demo-assets=<image/ を持つディレクトリ> を付けてビルドしてください。" >&2; \
            exit 1; \
        fi; \
    done; \
    cp -R /demo-assets/image /var/www/storage/app/public/image

# Render が PORT を入れる（既定 10000）。Caddy がこのポートで待ち受ける。PHP-FPM は 127.0.0.1:9000 だけ
ENV PORT=10000
EXPOSE 10000
# php の公式イメージは SIGQUIT で止める設定。Render は SIGTERM で止めるので、docker stop でも同じ SIGTERM にそろえる（render-entrypoint.sh が受けて、PHP-FPM と Caddy を止める）
STOPSIGNAL SIGTERM
ENTRYPOINT ["render-entrypoint"]
CMD []
