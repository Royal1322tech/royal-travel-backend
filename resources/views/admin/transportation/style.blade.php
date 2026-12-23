<style>
.tr-wrap{--tr-navy:#09234d;--tr-gold:#b4772d;--tr-muted:#68788e;--tr-border:#e4eaf2;--tr-bg:#f6f8fc;color:#182b47;max-width:1500px;margin:0 auto;min-width:0}
.tr-wrap *{box-sizing:border-box}
.tr-breadcrumb{display:flex;gap:8px;align-items:center;color:var(--tr-muted);font-size:12px;margin:4px 0 16px;flex-wrap:wrap}
.tr-breadcrumb a{color:#456080;text-decoration:none}
.tr-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin:0 0 20px;flex-wrap:wrap}
.tr-head h1{font-size:clamp(23px,3vw,32px);line-height:1.2;margin:0 0 6px;color:var(--tr-navy);letter-spacing:-.035em}
.tr-head p,.tr-muted{color:var(--tr-muted);font-size:13px;line-height:1.5;margin:0}
.tr-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.tr-btn{appearance:none;display:inline-flex;align-items:center;justify-content:center;min-height:38px;padding:9px 15px;border-radius:9px;border:1px solid #dce4ee;background:white;color:var(--tr-navy);font-weight:700;font-size:13px;text-decoration:none;cursor:pointer;white-space:normal;text-align:center;line-height:1.2}
.tr-btn:hover{background:#f0f4fa}
.tr-btn.primary{background:var(--tr-navy);border-color:var(--tr-navy);color:white}
.tr-btn.primary:hover{background:#173b72}
.tr-btn.gold{background:#fcf0dc;color:#925711;border-color:#efdbb7}
.tr-btn.danger{background:#fff5f4;color:#b42318;border-color:#f4c9c4}
.tr-btn:focus-visible,.tr-wrap input:focus-visible,.tr-wrap select:focus-visible,.tr-wrap textarea:focus-visible,.tr-tab:focus-visible{outline:2px solid #b4772d;outline-offset:2px}
.tr-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,165px),1fr));gap:13px;margin-bottom:20px}
.tr-stat,.tr-card{min-width:0;background:white;border:1px solid var(--tr-border);border-radius:13px;box-shadow:0 3px 12px #173b7208}
.tr-stat{padding:17px;border-top:3px solid #d6e1f0}
.tr-stat:nth-child(1){border-top-color:#d9a652}
.tr-stat:nth-child(2){border-top-color:#5c82bd}
.tr-stat:nth-child(3),.tr-stat:nth-child(4),.tr-stat:nth-child(5){border-top-color:#3f9d77}
.tr-stat span{font-size:12px;color:var(--tr-muted);font-weight:600}
.tr-stat strong{display:block;font-size:29px;font-variant-numeric:tabular-nums;color:var(--tr-navy);margin-top:10px}
.tr-card{padding:18px;margin-bottom:16px}
.tr-card h2,.tr-card h3{color:var(--tr-navy);margin:0 0 12px;font-size:16px;line-height:1.3}
.tr-card-title{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px}
.tr-card-title h2,.tr-card-title h3{margin:0}
.tr-filter{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:14px}
.tr-filter label{flex:1;min-width:min(100%,140px)}
.tr-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.tr-grid.three{grid-template-columns:repeat(3,minmax(0,1fr))}
.tr-field{display:flex;flex-direction:column;gap:6px;min-width:0;font-size:12px;font-weight:650;color:#314666}
.tr-field.full{grid-column:1/-1}
.tr-field input,.tr-field select,.tr-field textarea,.tr-input{display:block;width:100%;min-width:0;background:#f9fbfd;border:1px solid #dce4ee;border-radius:9px;padding:10px 11px;font:inherit;font-weight:500;color:#182b47;min-height:41px}
.tr-field textarea{min-height:78px;resize:vertical}
.tr-field small{font-weight:400;color:var(--tr-muted)}
.tr-check{display:flex;align-items:center;gap:8px;color:#354962;font-size:13px;font-weight:500}
.tr-check input{accent-color:var(--tr-navy);width:16px;height:16px}
.tr-form-footer{display:flex;align-items:center;gap:10px;justify-content:flex-end;flex-wrap:wrap;margin-top:14px}
.tr-table-wrap{overflow-x:auto;border:1px solid var(--tr-border);border-radius:11px}
.tr-table{width:100%;border-collapse:collapse;white-space:normal;font-size:13px;min-width:640px}
.tr-table th{font-size:11px;letter-spacing:.035em;color:#64758e;text-transform:uppercase;font-weight:700;background:#f5f7fb;text-align:start;white-space:nowrap;padding:12px 13px}
.tr-table td{border-top:1px solid #edf0f5;padding:14px 13px;vertical-align:middle;overflow-wrap:anywhere}
.tr-table tr:hover td{background:#fbfcfe}
.tr-table a:not(.tr-btn){color:#214e92;text-decoration:none;font-weight:700}
.tr-table a:not(.tr-btn):hover{text-decoration:underline}
.tr-badge{display:inline-flex;border-radius:999px;padding:5px 9px;line-height:1.2;font-size:11px;white-space:nowrap;font-weight:700;background:#edf1f6;color:#586b82}
.tr-badge.good{background:#e7f6ed;color:#20764e}
.tr-badge.warn{background:#fff1d6;color:#a66a11}
.tr-badge.bad{background:#fde9e7;color:#b52b20}
.tr-badge.info{background:#e7effe;color:#2259a8}
.tr-flash{border-radius:9px;padding:12px 15px;margin-bottom:14px;background:#eaf8f0;color:#1b6b47;border:1px solid #c7e7d5;font-size:13px}
.tr-flash.error{background:#fff1f0;color:#9b251c;border-color:#f3cbc6}
.tr-flash ul{margin:6px 0 0;padding-inline-start:20px}
.tr-profile{display:flex;gap:14px;align-items:center;flex-wrap:wrap}
.tr-avatar{width:56px;height:56px;border-radius:15px;display:grid;place-items:center;background:#e9eff9;color:var(--tr-navy);font-size:23px;font-weight:750;flex:0 0 56px}
.tr-profile h2{font-size:20px;margin:0 0 3px}
.tr-spacer{flex:1}
.tr-progress{display:grid;grid-template-columns:repeat(5,minmax(68px,1fr));margin:12px 0 5px;overflow:auto;text-align:center}
.tr-stage{display:flex;flex-direction:column;align-items:center;position:relative;font-size:11px;color:#77869a;gap:6px;min-width:65px}
.tr-stage:not(:last-child):before{content:"";height:2px;background:#e3e9f1;position:absolute;top:13px;left:50%;width:100%}
.tr-stage i{font-style:normal;position:relative;z-index:1;width:28px;height:28px;display:grid;place-items:center;border-radius:50%;background:#edf1f6;font-weight:750}
.tr-stage.done i{background:#2e966a;color:white}.tr-stage.done:before{background:#2e966a}
.tr-stage.current i{background:#09234d;color:white;box-shadow:0 0 0 4px #e4ecfa}.tr-stage.current{color:#09234d;font-weight:700}
.tr-tabs{display:flex;gap:6px;overflow:auto;background:white;border:1px solid var(--tr-border);border-radius:11px;margin-bottom:16px;padding:6px}
.tr-tab{display:inline-flex;align-items:center;gap:6px;white-space:nowrap;padding:10px 12px;border-radius:7px;color:#566987;text-decoration:none;font-size:12px;font-weight:650}
.tr-tab:hover{background:#f0f4fa}.tr-tab.active{background:#09234d;color:white}
.tr-split{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:15px}.tr-split>*{min-width:0}
.tr-key-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.tr-key{min-width:0;border:1px solid #e8edf4;border-radius:9px;padding:12px;background:#f9fbfd;overflow-wrap:anywhere}
.tr-key span{display:block;color:var(--tr-muted);font-size:11px;margin-bottom:5px}.tr-key strong{font-size:13px;color:var(--tr-navy);font-weight:650}
.tr-asset-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.tr-asset{padding:15px;border:1px solid var(--tr-border);border-radius:10px}
.tr-asset h3{font-size:16px}
.tr-asset-header{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:12px}
.tr-empty{padding:28px 12px;text-align:center;color:var(--tr-muted);font-size:13px}
.tr-inline-form{display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap}
.tr-inline-form .tr-field{flex:1;min-width:100px}
.tr-note{background:#fff8e9;border:1px solid #f4e3bf;border-radius:9px;padding:12px;margin:10px 0;color:#88570e;font-size:12px}
.tr-checklist{padding-inline-start:19px;font-size:13px;color:#52637a;line-height:1.6;overflow-wrap:anywhere}
.tr-actions details{position:relative}.tr-actions details summary{list-style:none;cursor:pointer}.tr-actions details form{margin-top:8px;background:white;border:1px solid var(--tr-border);border-radius:10px;padding:12px;min-width:min(240px,80vw)}
.tr-pagination{margin-top:14px;overflow:auto}.tr-pagination svg{width:18px;height:18px}
.tr-form-type{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:18px}.tr-type-option{border:1px solid var(--tr-border);border-radius:10px;background:#f8fafc;display:flex;gap:10px;align-items:center;padding:14px;font-weight:700;color:var(--tr-navy)}.tr-type-option:has(input:checked){background:#e9effa;border-color:#819ac0}
.tr-wrap [hidden]{display:none!important}
@media(max-width:950px){.tr-grid.three,.tr-key-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.tr-split{grid-template-columns:1fr}.tr-asset-grid{grid-template-columns:1fr}}
@media(max-width:560px){.tr-grid,.tr-grid.three,.tr-key-grid{grid-template-columns:1fr}.tr-card{padding:13px}.tr-head{gap:12px}.tr-head .tr-actions,.tr-head .tr-actions>.tr-btn{width:100%}.tr-form-type{grid-template-columns:1fr}.tr-form-footer .tr-btn{flex:1}.tr-progress{font-size:10px}.tr-filter label{flex:1 1 100%}}
</style>
