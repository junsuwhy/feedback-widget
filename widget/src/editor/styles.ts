// 光箱樣式。全部在 Shadow DOM 裡，不會影響宿主，也不受宿主影響。
export const EDITOR_CSS = `
.overlay{
  --ink:#16181d;--ink-2:#565c69;--line:#d9dce3;--surface:#ffffff;--surface-2:#f3f4f7;
  --accent:#2f5bd8;--accent-ink:#ffffff;--danger:#b3261e;--danger-bg:#fdecea;--ok:#1a7f4b;
  --stage:#23262e;--radius:10px;
  pointer-events:auto;position:absolute;inset:0;display:grid;place-items:center;
  background:rgba(12,14,18,.72);color:var(--ink);font-size:14px;line-height:1.5;
  -webkit-font-smoothing:antialiased;
}
.overlay *,.overlay *::before,.overlay *::after{box-sizing:border-box}
.dialog{
  width:min(1320px,calc(100vw - 32px));height:min(860px,calc(100vh - 32px));
  background:var(--surface);border-radius:14px;overflow:hidden;
  display:grid;grid-template-columns:minmax(0,1fr) 360px;grid-template-rows:auto auto minmax(0,1fr);
  box-shadow:0 24px 80px rgba(0,0,0,.45);
}
.head{grid-row:1;grid-column:1/-1;display:flex;align-items:center;gap:12px;padding:10px 12px 10px 18px;border-bottom:1px solid var(--line)}
.head h2{margin:0;font-size:15px;font-weight:650;letter-spacing:.01em;flex:1}
.x{width:32px;height:32px;border:0;border-radius:8px;background:transparent;color:var(--ink-2);cursor:pointer;display:grid;place-items:center}
.x:hover{background:var(--surface-2);color:var(--ink)}
.x svg{width:18px;height:18px}

/* ---- 左側：標註 */
.left{grid-row:3;min-width:0;min-height:0;display:flex;flex-direction:column;background:var(--stage)}
.annot{flex:1;min-height:0;display:flex;flex-direction:column}
.toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:6px 14px;padding:8px 12px;background:#2c303a;border-bottom:1px solid #1a1c22}
.group{display:flex;align-items:center;gap:2px}
.tool{width:34px;height:34px;border:0;border-radius:8px;background:transparent;color:#c9cdd6;cursor:pointer;display:grid;place-items:center}
.tool svg{width:19px;height:19px}
.tool:hover:not(:disabled){background:#3a3f4c;color:#fff}
.tool[aria-pressed="true"]{background:#e9ecf5;color:#16181d}
.tool:disabled{opacity:.35;cursor:default}
.colors{gap:6px}
.swatch{width:20px;height:20px;border-radius:50%;border:2px solid #2c303a;background:var(--c);cursor:pointer;padding:0;box-shadow:0 0 0 1px #5d6372}
.swatch[aria-checked="true"]{box-shadow:0 0 0 2px #fff}
.stage{flex:1;min-height:0;position:relative;overflow:hidden}
.stage mjs-marker-area{display:block;width:100%;height:100%}
.imgbar{display:flex;align-items:center;gap:12px;padding:8px 12px;background:#2c303a;border-top:1px solid #1a1c22;color:#aab0bd;font-size:12.5px}
.imgbar .hint{flex:1;min-width:0}
.link{border:0;background:none;padding:0;font:inherit;color:#9db8ff;cursor:pointer;text-decoration:underline;text-underline-offset:2px}
.link:hover{color:#c4d4ff}
.empty{flex:1;display:grid;place-items:center;padding:24px;color:#d5d8df;text-align:center}
.empty p{margin:0 0 14px;max-width:34ch}

/* ---- 右側：表單 */
.side{grid-row:3;min-height:0;overflow:auto;border-left:1px solid var(--line);display:flex;flex-direction:column}
form{display:flex;flex-direction:column;gap:16px;padding:18px;flex:1}
.field{display:flex;flex-direction:column;gap:6px}
label.lab,.lab{font-weight:600;font-size:13px}
.opt{font-weight:400;color:var(--ink-2);margin-left:6px}
input[type=text],textarea{
  width:100%;font:inherit;color:inherit;background:var(--surface);
  border:1px solid #b9bdc8;border-radius:8px;padding:9px 11px;
}
textarea{min-height:120px;resize:vertical}
input[type=text]::placeholder,textarea::placeholder{color:#8a8f9b}
input[type=text]:focus-visible,textarea:focus-visible{outline:2px solid var(--accent);outline-offset:1px;border-color:var(--accent)}
[aria-invalid="true"]{border-color:var(--danger)!important}
.types{display:flex;flex-wrap:wrap;gap:8px}
.types label{position:relative;cursor:pointer}
.types input{position:absolute;opacity:0;inset:0;margin:0;cursor:pointer}
.types span{display:block;padding:6px 12px;border:1px solid #b9bdc8;border-radius:999px;font-size:13px}
.types input:checked+span{background:var(--ink);border-color:var(--ink);color:#fff}
.types input:focus-visible+span{outline:2px solid var(--accent);outline-offset:2px}
.consent{display:flex;gap:10px;align-items:flex-start;padding:11px 12px;background:var(--surface-2);border-radius:8px;cursor:pointer;border:1px solid transparent}
.consent input{margin:3px 0 0;width:16px;height:16px;accent-color:var(--accent);flex:none}
.consent.bad{border-color:var(--danger)}
.msg{margin:0;font-size:13px;color:var(--danger)}
.alert{margin:0;padding:10px 12px;border-radius:8px;background:var(--danger-bg);color:#7a1a14;font-size:13px}
.actions{display:flex;justify-content:flex-end;gap:8px;margin-top:auto;padding-top:4px}
.btn{font:inherit;font-weight:600;border-radius:8px;padding:9px 16px;border:1px solid #b9bdc8;background:var(--surface);color:var(--ink);cursor:pointer}
.btn:hover:not(:disabled){background:var(--surface-2)}
.btn.primary{background:var(--accent);border-color:var(--accent);color:var(--accent-ink)}
.btn.primary:hover:not(:disabled){background:#2449b4}
.btn.danger{background:var(--danger);border-color:var(--danger);color:#fff}
.btn:disabled{opacity:.6;cursor:default}
.btn:focus-visible,.x:focus-visible,.tool:focus-visible,.swatch:focus-visible,.link:focus-visible{outline:2px solid #7aa2ff;outline-offset:2px}

/* ---- 放棄確認、完成、載入 */
.confirm{grid-row:2;grid-column:1/-1;display:flex;align-items:center;gap:10px;padding:10px 18px;background:#fff6dc;border-bottom:1px solid #ecd9a0}
.confirm p{margin:0;flex:1}
.done{display:flex;flex-direction:column;align-items:flex-start;gap:12px;padding:28px 18px}
.done h3{margin:0;font-size:18px;display:flex;align-items:center;gap:8px}
.done h3 svg{width:22px;height:22px;color:var(--ok)}
.done p{margin:0;color:var(--ink-2)}
.done a{color:var(--accent);font-weight:600}
.box{background:var(--surface);border-radius:14px;padding:28px 32px;max-width:420px;text-align:center;box-shadow:0 24px 80px rgba(0,0,0,.45)}
.box p{margin:0 0 16px}
.box .row{display:flex;gap:8px;justify-content:center}
.box.wide{max-width:560px;width:calc(100vw - 32px)}
.box h2{margin:0 0 18px;font-size:16px;font-weight:650}
.choices{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px}
.choice{font:inherit;color:inherit;display:flex;flex-direction:column;align-items:center;gap:6px;padding:20px 14px;border:1px solid #b9bdc8;border-radius:var(--radius);background:var(--surface);cursor:pointer}
.choice:hover{border-color:var(--accent);background:var(--surface-2)}
.choice:focus-visible{outline:2px solid #7aa2ff;outline-offset:2px}
.choice svg{width:28px;height:28px;color:var(--accent)}
.choice strong{font-size:15px}
.choice span{font-size:13px;color:var(--ink-2)}
.box .alert{margin-bottom:14px;text-align:left}
@media (max-width:480px){.choices{grid-template-columns:1fr}}
[hidden]{display:none!important}

@media (max-width:860px){
  .dialog{grid-template-columns:minmax(0,1fr);grid-template-rows:auto auto minmax(260px,52vh) auto;height:calc(100vh - 16px);width:calc(100vw - 16px);overflow:auto}
  .side{grid-row:4;border-left:0;border-top:1px solid var(--line);overflow:visible}
}
@media (prefers-reduced-motion:no-preference){
  .dialog,.box{animation:fw-in .16s ease-out}
  @keyframes fw-in{from{opacity:0;transform:translateY(6px)}}
}
`
