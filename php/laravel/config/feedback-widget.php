<?php

/*
 | feedback-widget 設定（SPEC §12 的同義設定，一個 Laravel 站就是一個站台）。
 | 機密一律從 env 讀，不要直接寫在這個檔案裡。
 */

return [

    // 總開關。關掉之後 @feedbackWidget 不輸出任何東西，API 一律回 403。
    'enabled' => env('FEEDBACK_WIDGET_ENABLED', true),

    // embedded：本站自己收件並開 GitHub issue。
    // relay：本站只簽 token，由中繼服務收件（見下方 relay 區塊）。
    'mode' => env('FEEDBACK_WIDGET_MODE', 'embedded'),

    // 站台代號，寫進送出紀錄與 issue 尾端的註解；只能用英數、底線、連字號。
    'site' => env('FEEDBACK_SITE', 'default'),

    /*
     | 路由（內嵌模式）
     */
    'register_routes' => true,
    'route_prefix' => '_feedback',
    'middleware' => ['web'],

    // 判斷「誰能回報」的 Gate ability。沒有定義這個 Gate 時一律拒絕。
    // 也可以改用 FeedbackWidget::authorizeUsing(fn ($user, $request) => ...) 覆寫。
    'ability' => 'feedback-widget.submit',

    // 回報送去哪裡。
    // github：上傳圖片並開 GitHub issue（需要下方的 repo 與 token）。
    // local：只存在本站的 feedback_submissions 資料表與圖片目錄，不連 GitHub；
    //        由本站自己做頁面來看（見 README「只存在本站」）。
    'destination' => env('FEEDBACK_DESTINATION', 'github'),

    /*
     | GitHub（destination = github 才需要）
     */
    'repo' => env('FEEDBACK_GITHUB_REPO'), // owner/repo

    'github' => [
        // 專用機器帳號的 PAT（classic 或 fine-grained），需要該 repo 的 write 權限。
        // GitHub App installation token 無法上傳附件。
        'token' => env('FEEDBACK_GITHUB_TOKEN'),
        // 以下兩個只有測試（指向假的 GitHub）時才需要改。
        'api_base' => env('FEEDBACK_GITHUB_API_BASE', 'https://api.github.com'),
        'uploads_base' => env('FEEDBACK_GITHUB_UPLOADS_BASE', 'https://uploads.github.com'),
        'timeout' => 20,
    ],

    'labels' => ['feedback'],
    'title_prefix' => true,
    'show_reporter_email' => false,
    // issue 標題前綴用哪個語系的類型名稱。
    'issue_locale' => 'zh-TW',

    'types' => [
        ['id' => 'bug', 'label' => ['zh-TW' => '錯誤', 'en' => 'Bug'], 'github_label' => 'bug'],
        ['id' => 'change', 'label' => ['zh-TW' => '修改需求', 'en' => 'Change request'], 'github_label' => 'enhancement'],
        ['id' => 'other', 'label' => ['zh-TW' => '其他', 'en' => 'Other']],
    ],

    /*
     | 圖片與限流
     */
    'allow_upload' => true,
    // capture：按下去直接擷取目前畫面（之後仍可改用上傳）。
    // ask：先讓使用者選「擷取目前畫面」或「上傳圖片」；allow_upload 為 false 時等同 capture。
    'image_source' => 'capture',
    // 注意 php.ini 的 upload_max_filesize／post_max_size 也要大於這個值。
    'max_image_bytes' => 5 * 1024 * 1024,
    'rate_limit_per_minute' => 5,

    // 還沒成功開單的圖片備份檔。必須是不對外的磁碟（不要用 public）。
    'backup_disk' => 'local',
    'backup_dir' => 'feedback-widget/pending',
    'backup_retention_days' => 7,
    // destination = local 時圖片長期保存的目錄（同一個 backup_disk），不受 backup_retention_days 影響。
    'image_dir' => 'feedback-widget/images',

    /*
     | 個資遮蔽 selector（SPEC §9）。附加在預設清單之後；
     | use_default_selectors 設為 false 可關閉預設清單。
     */
    'use_default_selectors' => true,
    'mask_selectors' => [],
    'ignore_selectors' => [],

    /*
     | widget 顯示
     */
    // null 時用 app()->getLocale()（底線會換成連字號）。
    'locale' => null,
    'release' => env('FEEDBACK_RELEASE'),
    'position' => 'bottom-right',
    // button：顯示浮動按鈕。
    // none：不顯示按鈕，由本站自己的元素開啟（加上 data-feedback-open 屬性，例如選單裡的一個項目）。
    'trigger' => 'button',

    // widget 靜態檔的位置；null 時用套件內建的 resources/widget。
    'assets_path' => null,

    // 送出紀錄用的資料庫連線；null 時用預設連線。
    'database_connection' => null,

    /*
     | 中繼模式
     */
    'relay' => [
        'url' => env('FEEDBACK_RELAY_URL'),       // 例如 https://feedback.example-studio.tw
        'secret' => env('FEEDBACK_RELAY_SECRET'), // 與中繼服務共用，至少 32 bytes
        'token_ttl' => 600,                       // 秒，上限 900
    ],
];
