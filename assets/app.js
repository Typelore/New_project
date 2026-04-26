function ready(fn) {
  if (document.readyState !== 'loading') fn();
  else document.addEventListener('DOMContentLoaded', fn);
}

ready(() => {
  document.querySelectorAll('.qr[data-code]').forEach(el => {
    const code = el.dataset.code;
    if (!code) return;
    const img = document.createElement('img');
    img.alt = 'QR code';
    img.width = el.clientWidth || 160;
    img.height = el.clientHeight || 160;
    img.src = `https://quickchart.io/qr?text=${encodeURIComponent(code)}&size=180&margin=2`;
    img.onerror = () => {
      img.remove();
      const fallback = document.createElement('div');
      fallback.textContent = code;
      fallback.style.padding = '10px';
      fallback.style.background = '#fff';
      fallback.style.color = '#111';
      fallback.style.borderRadius = '10px';
      el.appendChild(fallback);
    };
    el.appendChild(img);
  });
});
