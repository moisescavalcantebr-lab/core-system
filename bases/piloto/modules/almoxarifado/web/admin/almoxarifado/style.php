<style>
.epi-page .c-page-content{display:grid;gap:18px}
.epi-page .c-page-header{align-items:flex-start;gap:20px}
.epi-eyebrow{display:block;font-size:10px;letter-spacing:.12em;font-weight:700;color:var(--primary-color,#3b82f6);margin-bottom:8px}
.epi-page h1{font-size:24px;margin:0 0 8px}
.epi-page h2{font-size:17px;margin:0 0 14px}
.epi-page h3{font-size:16px}
.epi-page p,.epi-page small{color:var(--text-secondary);line-height:1.6}
.epi-page small{font-size:12px}
.epi-page .c-page-header p{margin:0;font-size:13px}
.epi-page .c-card{margin:0;min-width:0;overflow-wrap:anywhere;border-radius:12px;padding:20px}
.epi-page form{display:grid;gap:14px;max-width:760px}
.epi-page form[hidden]{display:none}
.epi-page label{display:grid;gap:7px;font-size:13px}
.epi-page .c-input{width:100%;box-sizing:border-box;min-width:0;border-radius:7px;min-height:42px}
.epi-page input[type=file]{padding:10px}
.epi-page .c-btn-secondary{min-height:42px;box-sizing:border-box;white-space:normal}
.epi-products{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:16px;align-items:stretch}
.epi-product{display:flex;flex-direction:column;gap:10px}
.epi-product h3{margin:4px 0 0;height:2.8em;line-height:1.4;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.epi-product>p{font-size:13px;margin:0}
.epi-product>.epi-description{height:4.8em;line-height:1.6;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.epi-product-photo,.epi-proof{display:block;width:100%;max-width:400px;max-height:260px;object-fit:contain;border-radius:8px;background:var(--bg-main)}
.epi-product-photo{max-width:none;height:180px;padding:8px;box-sizing:border-box;border:1px solid var(--border-color)}
.epi-placeholder{height:180px;display:flex;justify-content:center;align-items:center;background:var(--bg-main);border:1px solid var(--border-color);border-radius:8px;color:var(--text-secondary);font-size:28px;font-weight:700;letter-spacing:.08em}
.epi-size-tags{display:flex;gap:6px;margin:4px 0;height:32px;overflow-x:auto;flex-shrink:0;align-items:flex-start}
.epi-size-tags span{font-size:11px;border:1px solid var(--border-color);padding:4px 7px;border-radius:5px;color:var(--text-secondary);white-space:nowrap}
.epi-product>.c-btn-secondary,.epi-product-footer{margin-top:auto}
.epi-product-footer{display:flex;flex-direction:column;justify-content:flex-end;min-height:150px}
.epi-product-footer .epi-product-action{max-width:none}
.epi-product-footer>a{text-align:center}
.epi-add-button{color:var(--primary-color,#3b82f6)!important;border-color:var(--primary-color,#3b82f6)!important}
.epi-notice{padding:13px 16px;border-left:3px solid var(--primary-color,#3b82f6);background:var(--bg-card);font-size:13px;line-height:1.6}
.epi-table-wrap{overflow-x:auto}
.epi-page .c-table{width:100%;border-collapse:collapse;font-size:13px}
.epi-page th,.epi-page td{text-align:left;padding:12px;border-bottom:1px solid var(--border-color)}
.epi-page .c-table th{font-size:11px;background:var(--bg-main);color:var(--text-secondary)}
.epi-page .c-table tbody tr:hover{background:var(--bg-hover)}
.epi-page .c-table td{vertical-align:middle}
.epi-page .c-table td:first-child{font-weight:600}
.epi-table-secondary{display:block;font-size:11px;margin-top:4px}
.epi-state{white-space:nowrap;font-size:12px;padding:5px 8px;border:1px solid var(--border-color);border-radius:5px}
.epi-state.is-ready{color:var(--primary-color,#3b82f6);font-weight:700;background:color-mix(in srgb,var(--primary-color,#3b82f6) 10%,transparent)}
.epi-history{padding-left:20px;margin:0}
.epi-history li{padding:10px 0;border-bottom:1px solid var(--border-color)}
.epi-history small{display:block;margin-top:5px}
.epi-note{white-space:pre-wrap;overflow-wrap:anywhere}
.epi-page .epi-check{display:flex;align-items:center;gap:8px}
.epi-check input{width:18px;height:18px}
.epi-cart-form{max-width:none!important}
.epi-cart-summary{display:flex;gap:16px;align-items:center}
.epi-cart-summary>div{flex:1}
.epi-cart-summary h2{margin:0 0 6px}
.epi-cart-fields{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:20px}
.epi-thumb{display:block;width:64px;height:64px;max-width:none;max-height:none;object-fit:contain;border:1px solid var(--border-color);border-radius:7px;background:var(--bg-main);box-sizing:border-box;flex-shrink:0}
.epi-thumb[hidden]{display:none}
.epi-detail-thumb{width:96px;height:96px}
.epi-reason-preview{display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;max-width:240px;min-width:120px;line-height:1.5;margin-top:5px}
.epi-photo-dialog{background:var(--bg-card,#111827);color:var(--text-primary,#fff);border:1px solid var(--border-color,#334155);border-radius:12px;max-width:92vw;padding:16px}
.epi-photo-dialog::backdrop{background:rgba(0,0,0,.8)}
.epi-photo-dialog>img{display:block;max-width:85vw;max-height:78vh;object-fit:contain;margin-top:12px}
.epi-photo-dialog>button{float:right}
@media(max-width:650px){.epi-cart-fields{grid-template-columns:1fr}.epi-cart-summary{flex-wrap:wrap}.epi-cart-summary>div{min-width:120px}}
@media(max-width:560px){.epi-products{grid-template-columns:minmax(0,1fr)}.epi-page .c-page-header{flex-wrap:wrap}.epi-add-button{width:100%;text-align:center}.epi-page .c-card{padding:16px}}
.epi-navigation{display:flex;flex-wrap:wrap;gap:8px}.epi-navigation .c-btn-secondary{text-decoration:none;padding:10px 16px}.epi-navigation .is-active{color:var(--primary-color,#3b82f6);border-color:var(--primary-color,#3b82f6);background:color-mix(in srgb,var(--primary-color,#3b82f6) 10%,transparent)}

.epi-page .epi-filters{display:flex;align-items:end;gap:12px;flex-wrap:wrap;max-width:none;margin-bottom:18px}.epi-filters label{flex:1;min-width:150px}.epi-filters label:first-child{flex:2}.epi-filters>a{padding:10px 14px;text-align:center;text-decoration:none}.epi-pagination{display:flex;align-items:center;gap:12px;flex-wrap:wrap;font-size:13px}.epi-pagination>span{margin-right:auto;color:var(--text-secondary)}.epi-pagination>a{padding:10px 16px;text-decoration:none}.epi-catalog-identity{display:flex;gap:12px;align-items:center;min-width:210px}.epi-catalog-identity>div{max-width:260px}.epi-order-summary{display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap}.epi-order-summary>div{display:grid;gap:6px}.epi-page .epi-order-form{max-width:none}.epi-order-item-head{display:flex;gap:16px;justify-content:space-between;align-items:flex-start}.epi-order-item-head h2{margin-bottom:5px}.epi-item-evidence{display:flex;gap:14px;align-items:flex-start;margin:18px 0}.epi-item-evidence p{margin:5px 0}.epi-item-update{border-left:3px solid var(--border-color);padding:8px 12px;margin-bottom:14px}.epi-item-update p{margin:6px 0}.epi-item-controls{border-top:1px solid var(--border-color);padding-top:16px;margin-top:16px;display:grid;grid-template-columns:1fr 2fr;gap:14px;align-items:start}.epi-item-controls>button{justify-self:start}.epi-delivery-fields{display:grid;gap:12px;grid-column:1/-1}.epi-order-submit{display:grid;gap:10px}.epi-order-submit p{margin:0}.epi-order-submit>button{justify-self:start}@media(max-width:650px){.epi-item-controls{grid-template-columns:1fr}.epi-order-item-head{flex-direction:column}.epi-filters>button,.epi-filters>a{flex:1}.epi-item-evidence{flex-wrap:wrap}}
.epi-order-item>a,.epi-order-item>a:visited{color:var(--primary-color,#3b82f6);text-decoration:none;font-size:13px}.epi-order-item>a:hover{text-decoration:underline}

.epi-order-list-section{padding:0!important;overflow:hidden}.epi-order-columns,.epi-order-line{display:grid;grid-template-columns:minmax(190px,1.4fr) minmax(150px,1.3fr) minmax(115px,.8fr) minmax(120px,.8fr) 145px;gap:16px;align-items:center}.epi-order-columns{background:var(--bg-main);padding:13px 18px;color:var(--text-secondary);font-size:11px;border-bottom:1px solid var(--border-color)}.epi-order-list{list-style:none;padding:0;margin:0}.epi-order-list>li+li{border-top:1px solid var(--border-color)}.epi-order-line{list-style:none;padding:14px 18px;cursor:pointer;font-size:13px;min-height:88px;box-sizing:border-box}.epi-order-line::-webkit-details-marker{display:none}.epi-order-line::marker{content:''}.epi-order-line:hover{background:var(--bg-hover)}.epi-order-line:focus-visible{outline:2px solid var(--primary-color,#3b82f6);outline-offset:-3px}.epi-order-line>span{min-width:0}.epi-row-product{display:flex;gap:12px;align-items:center}.epi-row-product>span{min-width:0;display:grid;gap:3px}.epi-row-product strong{overflow-wrap:anywhere;line-height:1.4}.epi-row-product .epi-thumb{width:52px;height:52px}.epi-row-placeholder{display:flex;align-items:center;justify-content:center;font-size:12px;color:var(--text-secondary)}.epi-row-preview{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;line-height:1.5;overflow-wrap:anywhere}.epi-row-message{display:grid;gap:5px}.epi-row-updated{display:grid;gap:4px;overflow-wrap:anywhere}.epi-order-line .epi-state{white-space:normal;display:inline-block;line-height:1.4}.epi-row-toggle{color:var(--primary-color,#3b82f6);font-size:12px;display:flex;gap:6px;align-items:center}.epi-row-toggle::before{content:'+';font-size:18px}.epi-order-row[open]>.epi-order-line .epi-row-toggle::before{content:'−'}.epi-row-open{display:none}.epi-order-row[open]>.epi-order-line .epi-row-open{display:inline}.epi-order-row[open]>.epi-order-line .epi-row-closed{display:none}.epi-order-row[open]>.epi-order-line{background:var(--bg-main)}.epi-order-row-panel{padding:18px;border-top:1px solid var(--border-color)}.epi-order-row-panel>h2{font-size:15px}.epi-order-row-panel>a,.epi-order-row-panel>a:visited{color:var(--primary-color,#3b82f6);font-size:13px}.epi-order-row-panel .epi-item-controls{margin-top:14px}.epi-order-row-panel .epi-item-controls>button{margin-top:0}
@media(max-width:1050px){.epi-order-columns,.epi-order-line{grid-template-columns:minmax(180px,1.3fr) minmax(140px,1fr) 125px 130px}.epi-order-columns>span:nth-child(4),.epi-order-line>.epi-row-updated{display:none}}
@media(max-width:700px){.epi-order-columns{display:none}.epi-order-line{grid-template-columns:minmax(0,1fr) auto;gap:10px 14px;padding:14px;min-height:0}.epi-order-line>.epi-row-product{grid-column:1}.epi-order-line>.epi-row-message{grid-column:1/-1;grid-row:2}.epi-order-line>span:nth-child(3){grid-column:2;grid-row:1}.epi-order-line>.epi-row-updated{display:grid;grid-column:1;grid-row:3}.epi-order-line>.epi-row-toggle{grid-column:2;grid-row:3}.epi-order-row-panel{padding:14px}.epi-row-product .epi-thumb{width:44px;height:44px}}
</style>
