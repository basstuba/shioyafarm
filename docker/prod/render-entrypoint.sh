#!/bin/bash
# Render 用の1コンテナ（PHP-FPM と Caddy）の起動スクリプト。docker/prod/Dockerfile の target render の ENTRYPOINT。
# 順番：APP_KEY の確認 → DB の起動を待つ → DB の作り直し（条件を満たすときだけ）またはマイグレーション → キャッシュ → PHP-FPM と Caddy を起動。
# 途中で失敗したら、Caddy が待ち受けを始める前に非0で終わる（Render は「起動に失敗」として扱う）。
# 起動後は、PHP-FPM か Caddy のどちらかが終わったら、もう一方も止めてコンテナごと非0で終わる。
# パスワードなどの環境変数は表示しない（接続エラーのメッセージにも含まれうるため、DB の待ちでは例外の種類と SQLSTATE だけ出す）。
set -euo pipefail

cd /var/www

export PORT="${PORT:-10000}"

# 起動の準備中（DB の待ち・マイグレーション）に止められたときは、そのまま終わる（PID 1 は、handler がないと SIGTERM を無視するため）。
# PHP-FPM と Caddy を起動したあとは、下で付け替える
trap 'exit 143' TERM INT QUIT

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY が空です。Render の環境変数に設定してください（php artisan key:generate --show で作れます）。" >&2
    exit 1
fi

# DB の起動を待つ（最大約2分）。MYSQL_ATTR_SSL_CA が設定されていれば、TLS で接続する（TiDB Cloud など）
tries=0
until php -r '
    $dsn = sprintf("mysql:host=%s;port=%s;dbname=%s", getenv("DB_HOST"), getenv("DB_PORT") ?: "3306", getenv("DB_DATABASE"));
    $options = [PDO::ATTR_TIMEOUT => 5];
    $ca = getenv("MYSQL_ATTR_SSL_CA");
    if ($ca !== false && $ca !== "") {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
    }
    try {
        new PDO($dsn, getenv("DB_USERNAME"), getenv("DB_PASSWORD"), $options);
    } catch (Throwable $e) {
        fwrite(STDERR, get_class($e) . " (code " . $e->getCode() . ")" . PHP_EOL);
        exit(1);
    }
'; do
    tries=$((tries + 1))
    if [ "$tries" -ge 60 ]; then
        echo "DB に接続できませんでした。" >&2
        exit 1
    fi
    echo "DB の起動を待っています（${tries}/60）..."
    sleep 2
done

# 起動のたびに DB を作り直すのは、3つの条件がそろったときだけ（DEMO_RESET_ON_BOOT=true・DEMO_RESET_ALLOWED=true・APP_ENV=production）。
# Render の無料プランはディスクがなく、停止（15分アクセスがないと止まる）から起動するたびにデモを初期状態に戻したいため。
# 本番のデータがある DB には、DEMO_RESET_ALLOWED を true にしない（安全装置）
if [ "${DEMO_RESET_ON_BOOT:-}" = "true" ]; then
    if [ "${DEMO_RESET_ALLOWED:-}" = "true" ] && [ "${APP_ENV:-}" = "production" ]; then
        echo "DB を作り直します（migrate:fresh --seed → DemoSeeder）。"
        php artisan migrate:fresh --seed --force
        php artisan db:seed --class=DemoSeeder --force
    else
        echo "DEMO_RESET_ON_BOOT=true ですが、DEMO_RESET_ALLOWED=true と APP_ENV=production がそろっていないため、作り直しません。" >&2
        php artisan migrate --force
    fi
else
    # 未適用のマイグレーションだけを流す（既存のデータは消さない）
    php artisan migrate --force
fi

# 画像は storage/app/public（イメージに入れたもの）から配信する
[ -L public/storage ] || php artisan storage:link

php artisan config:cache
php artisan route:cache
php artisan view:cache

php-fpm &
fpm_pid=$!
caddy run --config /etc/caddy/Caddyfile --adapter caddyfile &
caddy_pid=$!

# Render が止めるとき（SIGTERM。php の公式イメージの STOPSIGNAL は SIGQUIT なので、Dockerfile で SIGTERM にしたうえで、念のため QUIT も受ける）は、
# 両方に終了を伝えて、正常終了にする
stopping=0
stop_all() {
    stopping=1
    kill -TERM "$fpm_pid" "$caddy_pid" 2>/dev/null || true
}
trap stop_all TERM INT QUIT

echo "起動しました（PORT=${PORT}）。"

# どちらかが終わるまで待つ（シグナルで wait が中断されたときも、ここに戻る）
status=0
wait -n "$fpm_pid" "$caddy_pid" || status=$?

if [ "$stopping" -eq 1 ]; then
    wait || true
    exit 0
fi

# 片方が落ちた：もう一方も止めて、コンテナごと非0で終わる（Render が再起動する）
echo "PHP-FPM か Caddy が終了しました（終了コード ${status}）。コンテナを終了します。" >&2
kill -TERM "$fpm_pid" "$caddy_pid" 2>/dev/null || true
wait || true
exit "$((status == 0 ? 1 : status))"
