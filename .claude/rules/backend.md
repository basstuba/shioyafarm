---
paths:
  - "src/app/**/*.php"
  - "src/routes/**/*.php"
  - "src/database/**/*.php"
---

# バックエンドの規約

## レイヤー構成

**Controller → Service → Repository（インターフェース） → Eloquentモデル** の順に依存する。参考実装は `HomeController` → `HomeService` → `ItemRepository` / `NoticeRepository`。

- **ルートとビュー**：データも処理もない静的なページ（利用規約・送料案内など）は、コントローラーを作らず `Route::view('/パス', 'ビュー名')->name(...)` で書く。POST と組になっているフォームの表示は、クロージャで view を返さず、その POST を受けるコントローラーの `create()` で view を返す（リソースコントローラーの命名。例：`AdminPasswordResetController::create()`、`AdminAuthController::create()`）。
- **Controller**：シングルアクション（`__invoke`）か薄く保つ。ロジックは書かず、Serviceをメソッドインジェクションで受け取る。処理の最初と最後に `Log::debug('XxxController start')` / `Log::debug('XxxController end')` を出力する。
- **Service**（`app/Services`）：コンストラクタでリポジトリの**インターフェース**を受け取る。具象クラスやモデルに直接依存しない。
- **Repository**（`app/Repositories`）：`app/Repositories/Interfaces/XxxRepositoryInterface.php` を実装する。実装メソッドには `#[Override]` を付ける。
- **新しいリポジトリは必ず `app/Providers/RepositoryServiceProvider.php` でバインドする。** 忘れると解決時にエラーになる。
- **バリデーション**：FormRequest（`app/Http/Requests`）に書き、`messages()` で日本語のエラーメッセージを定義する。似た入力のFormRequest（検索条件・ID・パスワードなど）や共通のトレイト・`App\Support` のクラスがあるので、新しく作る前に既存のものを確認する。
- **Livewire**（`app/Livewire`）：Controller と同じ層として扱う。Service だけに依存し、リポジトリやEloquentの問い合わせを直接書かない（モデルは型やServiceから受け取った値として使うだけ）。Serviceは `mount()` / `render()` / アクションのメソッドインジェクションで受け取る。複数のコンポーネントで共通の処理は `app/Livewire/Concerns` のトレイト（`WithXxx`）にする。
- **Services の値オブジェクトと Store**：`app/Services` には Service のほかに、Service が受け渡す値（`OrderSummary`、`CartLine`、`PendingOrder` など。`final readonly class`）と、セッション・キャッシュへの出し入れだけを持つクラス（`PendingOrderStore`、`OrderTokenStore` のような `*Store`）を置く。DBを使うものはリポジトリにする。外部サービス（Stripe）は `app/Services/Payment` のインターフェース（`PaymentGatewayInterface`）越しに使う。商品画像の読み込み・縮小・保存（GD・ストレージ）も同じ形で、`app/Services/ProductImage` のインターフェース（`ProductImageStorageInterface`）越しに使う（`AppServiceProvider` でバインドする）。
- **Http/Responses**（`app/Http/Responses`）：Service の結果を、リダイレクト・エラー表示などのHTTPの応答に変える処理を、複数のコントローラーで共有するときに置く（`CheckoutResponder` と、その違いの設定 `CheckoutFlow`、注文・予約の取消の `OrderCancelResponder`）。CSRFトークンの期限切れ（419）の戻し方は `ExpiredPageResponder`（下の「認証」）。Fortify の応答を差し替えるクラス（`FailedPasswordResetLinkRequestResponse`）もここに置く。
- **結果の返し方**：Service の処理の結果が成功・失敗の2つで収まらないとき（処理中・確認できない・すでに完了など）は、例外や真偽値ではなく `app/Enums` の `*Result` の enum（`CheckoutResult`、`CartAddResult`、`BankTransferCancelResult`）を返し、呼び出し側（Controller / Livewire / CheckoutResponder）が `match` で応答を選ぶ。入力の誤りは `ValidationException` で返す。
- `app/Http/Controllers` は設計書の全ルートが実装済み（スタブは残っていない）。機能を足す・直すときは、同じ画面群のコントローラー（例：管理画面の注文なら `AdminPurchaseController`）があればアクションを足し、なければ新しく作る。
- クラスやメソッドには日本語のdocblockを付ける（例：`/** 商品リポジトリ */`、`/** おすすめ商品を取得 */`）。次のメソッドだけは省略してよい。
  - プロパティ昇格だけのコンストラクタ
  - `#[Override]` を付けた実装（親クラス・インターフェース・トレイトの abstract に説明を書く。補足があるときだけ書く）
  - Livewire の `render()`
  - 親・インターフェース・トレイトのメソッドを実装するときは、docblock の有無にかかわらず `#[Override]` を付ける。

## 型とPHPDoc（PHP 8.4）

型はコードに書き、PHPDocには型宣言で表せないことだけを書く。PHPDocの型は Larastan（`phpstan.neon`）で検査される。

- 引数・戻り値・プロパティには型宣言を必ず書く。型宣言と同じ内容の `@param` / `@return` / `@var` は書かない。
- クラス定数には型を付ける（`private const int NOTICE_LIMIT = 5;`）。
- 依存はコンストラクタのプロパティ昇格で受け取る（`private readonly ItemRepositoryInterface $itemRepository`）。
- PHPDocに書くのは次の場合だけ。
  - コレクション・ページネーターの中身：`@return Collection<int, Item>`、`@return LengthAwarePaginator<int, Item>`
  - リレーション：`@return HasMany<Purchase_history, $this>`、`@return BelongsTo<Item, $this>`
  - 配列の形：`@param array{name: string, price: int} $data`、`@return array<string, string>`
  - 呼び出し側で処理してほしい例外：`@throws`
- Eloquentモデルのカラムは `@property` で書かない（Larastanがマイグレーションから読み取る）。

## メール・入力・回数制限の共通処理

- **メール**（`app/Mail`）：しおや農園から送るメールは `App\Mail\ShopMail`（`Mailable` を継承した抽象クラス）を継承する。差出人・署名の名前とアドレス（`config('mail.from')`）、件名の接頭辞（`SUBJECT_PREFIX`＝「【しおや農園】」）、お問い合わせページのURLはここで決める。個別のメールに直書きしない。
- **メールの送信**：会員登録・購入・予約のお礼のように、保存のあとに送る通知は `App\Support\DeferredMail::send($build, $failureMessage, $context)` で、レスポンスを返した後（`defer`）に送る。画面の表示はメールサーバーを待たず、送信に失敗しても例外は外に出さずログ（`Log::error`）に残す（保存済みのため）。送信の成否を画面に返す必要があるもの（パスワード再設定・管理者の二段階認証のコード・管理画面からのメール）は、従来どおり同期で `Mail::send()` する。
- **Fortify のルートの回数制限**：Fortify のルートには limiter を設定できないため、`App\Http\Middleware\ThrottleFortifyRoutes`（`bootstrap/app.php` で web グループに追加）の `LIMITERS`（ルート名 => limiter 名の対応表）に足す。limiter 本体は `FortifyServiceProvider` の `RateLimiter::for(...)` で決める。
- **管理画面の ID の検証**：管理画面の削除・修正の FormRequest は、`App\Http\Requests\Concerns\ValidatesRecordId` トレイトで ID の規則（必須・1以上の整数）と、形が不正なときの扱い（存在しない対象と同じ扱い）をそろえる。FormRequest ごとに ID の規則を書き直さない。
- **入力の整形**：フォームの入力の前後の空白の除去・全角の数字の半角化は `App\Support\FormText`（`trim()`・`halfWidth()`・`number()`）を使い、FormRequest の `prepareForValidation()` などで呼ぶ。文字列でない値は、検証のエラーにするためそのまま返す。FormRequest ごとに `mb_convert_kana` などを書き直さない。

## ルート名とヘッダーナビ

ヘッダーのナビはルート名で切り替わる。`ViewServiceProvider` が `HeaderComposer` を `layouts.header` に紐づけていて、HeaderComposerは現在のルート名を次のパターンと照合し、`app/Support/Nav.php` のメニューを選ぶ。

| ルート名パターン | 用途 | ナビ |
|---|---|---|
| `top.*` | トップページ・お問い合わせ | ログイン状態で `Nav::topAuth()`（マイページあり・ログアウトなし）/ `Nav::top()` |
| `info.*` | 送料案内・規約などの静的ページ | ログイン状態で `Nav::topAuth()` / `Nav::top()` |
| `shop.mypage.*` | マイページ・登録情報変更ページ | `Nav::mypage()`（「マイページ」なし・ログアウトあり。ログイン必須のためログイン中のナビだけ） |
| `shop.cart`, `shop.checkout.*`, `shop.reservation.*` | カート・購入手続き・予約手続き | `Nav::shopCart()` |
| `shop.*` | ショップ全般 | ログイン状態で `Nav::shopAuth()` / `Nav::shopGuest()` |

- ログイン中は、マイページ以外のすべてのページのヘッダーに「マイページ」を出す。`top.*` / `info.*` はトップ用の `Nav::topAuth()`（ログアウトは出さない）、`shop.*` は `shopAuth()` / `shopCart()` が持っている。マイページ上（`shop.mypage.*`）では `Nav::mypage()` を使い、「マイページ」を出さない。
- SP（768px未満）のヘッダーには、`'sp' => 'bar'` を付けた項目（オンラインショップ・ログイン・カート・マイページなど、よく使うもの）だけを並べ、残りは「メニュー」ボタンで開くパネルに入れる。PCは全項目を横に並べる。振り分けは `Nav::split()` / `Nav::isSpBar()` で行い、Bladeやテストで判定を書き直さない。ナビに項目を追加するときは、SPのヘッダーに出すかどうかを決めて印を付ける（付け忘れるとメニュー側に入る）。SPのヘッダーに出す項目は、幅320pxで1行に収まるよう2つまでにする。
- 新しいルートには必ず `->name()` を付け、上記のプレフィックスに合わせる。どれにも一致しないとナビが空になる。
- `$navMap` は上から順に照合し、最初に一致したものが使われる。パターンを追加するときは、具体的なもの（`shop.cart` など）を、広いもの（`shop.*`）より前に書く。
- `Nav.php` のリンクは `route(...)` で書く（`'url' => '#'` の仮置きは使わない）。ナビに載せるページを足すときは、`Nav.php` のメニューに `route('...')` の項目を足す。
- 存在しないURLの fallback（`top.not-found`）も `top.*` に一致するので、404ページのヘッダーは `top.*` と同じナビになる。
- 管理画面のサイドメニュー・トップのカードのリンクは、このナビとは別に `app/Support/AdminNav.php`（`route()` で書く）にまとめてある。

## モデル

- クラス名はテーブル名に合わせてアンダースコア区切りにしている（`Delivery_address`、`Purchase_history`、`Purchase_history_item`）。新しいモデルもこの命名に従う。
- スキーマは `docs/05-table-specification.md` と `docs/06-er-diagram.md` を正とする。

## マイグレーション

- **`main` またはリモートに入ったマイグレーションファイルは書き換えない。** カラムの追加・変更・削除やインデックスの追加は、修正用のマイグレーションを新しく作って行う。
  - 例：`php artisan make:migration add_stock_to_items_table --table=items`
  - ファイル名は `add_<カラム>_to_<テーブル>_table` / `change_<カラム>_in_<テーブル>_table` / `drop_<カラム>_from_<テーブル>_table` のように、何をするかがわかる名前にする。
- **書き換えてよいのは、`main` にもリモートにもない、作業中のファイルだけ。** `main` にコミット済みのもの、DBに適用済み（`migrate:status` が `Ran`）のものは、hookで書き換えがブロックされる。
  - `migrate` する前に、`docs/05-table-specification.md` と見比べて内容を確定させる。
  - 作業中のファイルを開発DBに適用した後に誤りに気づいた場合は、そのファイルを `migrate:rollback` してから直し、`migrate` し直してよい（ユーザーへの確認は不要。報告はする）。rollback の前に `migrate:status` で、戻る範囲に `main` やリモートに入ったものが含まれないことを確かめる。含まれる場合は rollback せず、修正用のマイグレーションを追加する。
  - `migrate:rollback` はメインセッションだけが行う（サブエージェントは hook でブロックされる）。サブエージェントは、必要になったら止めて報告する。
- `down()` には `up()` を元に戻す処理を必ず書く。
- カラムの型や属性を変更する場合は `->change()` を使う。変更前の属性（`nullable`、`default`、`comment` など）は引き継がれないので、残したいものはすべて書き直す。
- スキーマを変更したら、`docs/05-table-specification.md` と `docs/06-er-diagram.md` との違いを報告に含める。設計書の更新はユーザーに確認してから、同じ作業ブランチ内で行う（全機能の実装後にまとめて直すのではない）。

## 認証

- ユーザーはFortifyで認証する（`app/Actions/Fortify`、`FortifyServiceProvider`）。2FAのカラム（two_factor_*）は Fortify 標準のものだが、会員には二段階認証を付けない方針のため使っていない。
- 管理者は別の `Admin` モデル・テーブルで、ログインも別（`AdminAuthController`、`auth/admin/login`）。管理画面のルートにユーザー用の認証を流用しない。
  - 管理者は `admin` ガード（`config/auth.php`。プロバイダー `admins`、`Admin` モデルは Authenticatable）。ルート名は `admin.login`（GET。`AdminAuthController::create()`）・`admin.login.store`（POST。`throttle:admin-login`）・`admin.logout`・`admin.home`。ログイン前は `guest:admin`、ログイン後は `auth:admin` を使う。
  - 未ログインで `auth:admin` のルートを開いたときは `/admin/login` へ（`bootstrap/app.php` の `AuthenticationException` の render。`redirect()->guest()` を通らないので、会員のログインの戻り先 `url.intended` は書き換えない）。管理者としてログイン済みで `guest:admin` のルートを開いたときは `redirectUsersTo` で `/admin` へ。
  - ログアウト・退会はLaravel標準どおり `session()->invalidate()` と `regenerateToken()` でセッション全体を破棄する（管理者のログアウトは `Auth::guard('admin')->logout()` も行う）。同じブラウザで会員・管理者の両方にログインしていた場合は両方ログアウトされる（同時ログインは本番でまず起きないため分離しない）。`AuthenticateSession` が `auth:admin` のリクエストで保存する `password_hash_admin` も invalidate で消えるため、次に別の管理者がログインしても不一致にならない。ログイン時のセッションIDの作り直しは `attempt()` が行う（Controller では `regenerateToken()` だけ）。
  - CSRFトークンが古い（419）とき、次のルートだけは `App\Http\Responses\ExpiredPageResponder`（`bootstrap/app.php` の例外処理）が、案内つき（flash の `status`、または `errors`）で元のページへ戻す。それ以外・JSON・Livewire（`X-Livewire`）は従来どおり419のページ。Laravel は描画の前に `TokenMismatchException` を 419 の `HttpException` に変えるため、`HttpException` で受けて 419 だけ扱う。対象はルート名の `match` で決める（新しい送信ルートを足すときは、この `match` と案内の定数に足す）。
    - 認証まわり（管理者のログイン状態を見ない）：会員のログイン `login.store`・管理者のログイン `admin.login.store`（どちらもメールアドレスだけ残してログインページへ）、管理者のパスワード再設定の送信 `admin.password.email`（送信ページへ）・`admin.password.update`（トークンがあれば再設定ページへ、なければ送信ページへ）、管理者の二段階認証のコードの送信 `admin.two-factor.store`・再送 `admin.two-factor.resend`（入力待ちが残っていれば `/admin/two-factor` へ、なければログインページへ。再送は「もう一度『コードを再送する』を押してください」の案内）。
    - 管理画面の操作（`forAdmin()` で包む。管理者がログインしていなければ、応答の中身より先に `admin.login` へ戻す）：
      - 一覧・トップへ戻すもの：管理者のログアウト `admin.logout`（`admin.home` へ。`status`）、会員の物理削除 `admin.users.delete`（見ていた会員一覧へ。`errors` の `delete`）、注文・予約の取消 `admin.purchase.cancel`・`admin.reservations.cancel`（取消の前に見ていた一覧へ。`errors` の `cancel`）、お知らせの削除 `admin.notices.delete`（見ていた一覧（検索条件・ページ）へ。`errors` の `delete`）、資材の削除 `admin.materials.delete`（資材一覧へ。`errors` の `delete`）。戻り先の一覧の URL は `AdminUserListUrl::previousOrIndex()`・`AdminListUrl::previousOrIndex()` で決める。
      - 入力を残してフォームへ戻すもの（`backToForm()`。`_token` と、商品は画像を除いた入力を `withInput` で残し、`errors` の `form` に案内）：掲載商品の登録 `admin.items.store`（登録ページ）・修正 `admin.items.update`（hidden の `id` の修正ページ）、お知らせの作成 `admin.notices.store`・修正 `admin.notices.update`、資材の追加 `admin.materials.store`・修正 `admin.materials.update`（入力を残して資材一覧のモーダルを開く）。修正で `id` が不正なときは（`validId()`）フォームではなく一覧へ戻し、`errors` の `item`・`notice`・`material` に出す。
      - メール送信 `admin.mail.send`：宛先の種類・IDが正しければメール作成ページへ戻し（タイトル・本文・戻り先を残し、`errors` の `send`）、不正なら種類の一覧（種類も不正なら会員一覧）へ戻す（`MailTarget`）。
    - テストでは CSRF 検証がスキップされるので、`$this->app['env'] = 'local'` にして有効にする。
  - 管理者のパスワード再設定（会員の Fortify とは別の仕組み）：パスワードブローカー `admins`（`config/auth.php`。トークンは `admin_password_reset_tokens`、期限60分・再送信60秒）を `AdminPasswordResetService` が使う。ルート名は `admin.password.request`（GET）・`admin.password.email`（POST）・`admin.password.reset`（GET `{token}`）・`admin.password.update`（POST）で、すべて `guest:admin`。メールは `Admin::sendPasswordResetNotification` から `AdminPasswordResetMail` を同期送信する（失敗時にトークンを消す処理は会員と共通のトレイト `SendsPasswordResetMail`。ブローカー名は `Admin::PASSWORD_BROKER`）。リクエストは会員の `PasswordResetLinkRequest`・`NewPasswordRequest` を継承する。
  - 管理者の二段階認証（メールのワンタイムコード。会員には付けない）：`config/auth.php` の `admin_two_factor`（`ADMIN_TWO_FACTOR_ENABLED`。既定オン、公開デモだけオフ。有効期限10分・失敗上限5回・再送60秒）。オンのとき `AdminAuthController::login` はログインせず、パスワードを確かめてコードを送り、入力待ちの管理者IDをセッションに入れて（`AdminTwoFactorStore`）`admin.two-factor`（GET）へ移す。確認は `admin.two-factor.store`、再送は `admin.two-factor.resend`（すべて `guest:admin`）。コードは HMAC-SHA256（`App\Support\AdminTwoFactorHash`、鍵は app.key）にして `admin_two_factor_codes`（管理者ごとに1件）に保存し、`AdminTwoFactorService` が扱う。パスワードの照合は `Auth::guard('admin')->validate()`（Timebox のため自前で照合しない）。失敗回数・再送の1分判定は条件付き UPDATE の更新件数で判定する（並行リクエスト対策）。再送では失敗回数を引き継ぎ、0に戻るのはログインし直したときだけ。送信・再送は `throttle:admin-two-factor`（入力待ちの管理者IDごと1分10回）。照合は条件付き DELETE（code・期限）の件数で行う。間違いは管理者ごとに1時間20回まで（RateLimiter `admin-two-factor-misses|{id}`、出し入れは `AdminTwoFactorMissStore`。ログインし直しても合算し、成功しても消さない。超えたら1時間コードを送らない）。入力待ちのセッションにはパスワードのハッシュから作った fingerprint を入れ、パスワードが変わったら入力待ちを解く（再設定の完了時はコードも削除）。メールは `AdminTwoFactorCodeMail` を同期送信。文言は `lang/ja/admin_two_factor.php`。管理者のログインを通すテストで二段階認証を経ないものは、`config(['auth.admin_two_factor.enabled' => false])` にする。
  - ログインの試行回数の制限は `FortifyServiceProvider::loginLimit()` を会員（`login`）と管理者（`admin-login`）で共有する（同じメールアドレスで1分5回、カウントは別）。`AdminLoginRequest` は `LoginRequest` を継承して、ルールと文言を共有する。
  - テストでは、`auth:admin` が通ると既定のガードが admin に切り替わり、アプリを使い回すテストでは次のリクエストにも残る。会員のリクエストが続くときは `Auth::shouldUse('web')` で戻す。
