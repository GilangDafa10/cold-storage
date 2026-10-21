{{-- Standalone PDA screens share the panel's compact control dimensions. --}}
<style>
.kent-plain-forms { --wms-form-control-height:40px; --wms-form-input-size:13px; --wms-form-line-height:20px; --wms-form-radius:11px; }
.kent-plain-forms label { margin:14px 0 6px; font-size:12px; line-height:18px; font-weight:500; }
.kent-plain-forms input:not([type="checkbox"]):not([type="radio"]), .kent-plain-forms select {
    min-height:var(--wms-form-control-height); height:var(--wms-form-control-height); padding:9px 12px;
    border-radius:var(--wms-form-radius); font-size:var(--wms-form-input-size); line-height:var(--wms-form-line-height);
}
.kent-plain-forms textarea { min-height:88px; padding:10px 12px; border-radius:var(--wms-form-radius); font-size:var(--wms-form-input-size); line-height:var(--wms-form-line-height); resize:vertical; }
.kent-plain-forms form button { min-height:var(--wms-form-control-height); padding:9px 14px; font-size:13px; line-height:20px; }
.kent-plain-forms input[type="checkbox"], .kent-plain-forms input[type="radio"] { width:18px; min-height:18px; height:18px; padding:0; flex:none; }
.kent-plain-forms label:has(input[type="checkbox"]), .kent-plain-forms label:has(input[type="radio"]) { display:flex; align-items:flex-start; gap:8px; min-height:44px; font-weight:400; font-size:13px; line-height:20px; }
@media(max-width:639px),(pointer:coarse) {
    .kent-plain-forms { --wms-form-control-height:44px; --wms-form-input-size:16px; --wms-form-line-height:24px; }
}
</style>
