/* Ad slot recommendations and safe client-side preview; server validates and optimizes on submit. */
(() => {
  'use strict';
  const slot = document.getElementById('hmAdSlot');
  const input = document.getElementById('hmAdImageInput');
  const recommendation = document.getElementById('hmAdRecommended');
  const metrics = document.getElementById('hmAdImageInfo');
  const preview = document.querySelector('[data-hm-ad-preview]');
  if (!slot || !input || !recommendation || !metrics || !preview) return;
  const placements = {header:'أسفل الهيدر',content:'وسط المحتوى',footer:'قبل الفوتر'};
  let objectUrl = null;
  const describeSlot = () => {
    const choice = slot.selectedOptions[0];
    recommendation.textContent = `المقاس الإرشادي: ${choice.dataset.width} × ${choice.dataset.height} بكسل (${placements[slot.value] || 'الإعلان'}). يمكن رفع أبعاد أخرى بنفس نسبة عرضها الأصلية.`;
  };
  const clearPreview = () => {
    if (objectUrl) URL.revokeObjectURL(objectUrl);
    objectUrl = null;
    preview.hidden = true;
    preview.removeAttribute('src');
  };
  slot.addEventListener('change', describeSlot);
  input.addEventListener('change', () => {
    clearPreview();
    metrics.textContent = '';
    const file = input.files && input.files[0];
    if (!file) return;
    if (!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size > 8*1024*1024) {
      metrics.textContent = 'الملف غير مدعوم أو يتجاوز 8MB. اختر PNG أو JPG أو WebP.';
      return;
    }
    objectUrl = URL.createObjectURL(file);
    preview.onload = () => {
      if (preview.naturalWidth && preview.naturalHeight) {
        metrics.textContent = `الأبعاد الأصلية: ${preview.naturalWidth} × ${preview.naturalHeight} بكسل | حجم الملف: ${(file.size/1024).toFixed(1)} KB — سيتم ضغطه وتصغيره عند الحفظ.`;
      }
    };
    preview.onerror = () => { metrics.textContent='تعذر عرض الصورة المختارة. تأكد من سلامة الملف.'; clearPreview(); };
    preview.src = objectUrl;
    preview.hidden = false;
  });
  window.addEventListener('pagehide', clearPreview, {once:true});
  describeSlot();
})();
