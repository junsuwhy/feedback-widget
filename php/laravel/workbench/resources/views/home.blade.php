@extends('workbench::layout')

@section('title', '首頁')

@section('content')
    @guest
        <div class="card notice" data-testid="guest-notice">
            目前未登入，所以看不到右下角的回報按鈕。請點右上角「以管理員登入」。
        </div>
    @endguest

    <div class="card">
        <h1>報名表</h1>
        <p>這一頁放了幾種常見的元素，用來測試擷圖、遮蔽與標註。</p>
        <form onsubmit="event.preventDefault(); document.getElementById('form-result').textContent = '已送出（假的）';">
            <div class="grid">
                <div>
                    <label for="name">姓名</label>
                    <input id="name" name="name" value="陳大文">
                </div>
                <div>
                    <label for="date">活動日期</label>
                    <input id="date" name="date" type="date" value="2026-12-05">
                </div>
                <div>
                    <label for="session">場次</label>
                    <select id="session" name="session">
                        <option>上午場</option>
                        <option selected>下午場</option>
                    </select>
                </div>
                <div>
                    <label for="idno">身分證字號（已標 data-feedback-mask）</label>
                    <input id="idno" name="idno" value="A123456789" data-feedback-mask>
                </div>
                <div>
                    <label for="password">密碼</label>
                    <input id="password" name="password" type="password" value="hunter2-secret">
                </div>
            </div>
            <label for="note">備註</label>
            <textarea id="note" name="note" rows="3">需要素食餐點。</textarea>
            <p>
                <button type="submit">送出報名</button>
                <button type="button" class="secondary" id="trigger-error"
                        onclick="console.error('範例站：按鈕觸發的 console.error'); setTimeout(function () { throw new Error('範例站：未處理的例外'); }, 0);">
                    製造一個 console error
                </button>
                <span id="form-result"></span>
            </p>
        </form>
    </div>

    <div class="card" data-feedback-ignore>
        <strong>這一塊標了 <code>data-feedback-ignore</code></strong>：擷圖時應該整塊不見。
    </div>

    <div class="card">
        <h2>聯絡資訊</h2>
        <p>客服信箱：<span data-feedback-mask>service@example.test</span>（已標 <code>data-feedback-mask</code>）</p>
        <p>電話：<span class="rr-mask">02-1234-5678</span>（已標 <code>.rr-mask</code>）</p>
    </div>
@endsection
