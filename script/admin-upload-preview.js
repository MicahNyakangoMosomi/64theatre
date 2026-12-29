(() => {
  function initUploadPreviews() {
    document.querySelectorAll('.upload-drop[data-rec-w]').forEach(drop => {
      const input = drop.querySelector('input[type="file"]');
      if (!input) return;

      const recW = Number(drop.dataset.recW || 0);
      const recH = Number(drop.dataset.recH || 0);
      const minW = Number(drop.dataset.minW || 0);
      const minH = Number(drop.dataset.minH || 0);
      const fileNameEl = drop.querySelector('[data-upload-name]');

      let previewWrap = drop.parentElement.querySelector('[data-upload-preview]');
      if (!previewWrap) {
        previewWrap = document.createElement('div');
        previewWrap.className = 'upload-preview-card';
        previewWrap.dataset.uploadPreview = '';
        previewWrap.hidden = true;
        drop.insertAdjacentElement('afterend', previewWrap);
      }

      input.addEventListener('change', () => {
        const file = input.files?.[0];
        if (!file) {
          if (fileNameEl) fileNameEl.textContent = drop.dataset.emptyLabel || 'No image selected';
          previewWrap.hidden = true;
          previewWrap.replaceChildren();
          return;
        }
        if (fileNameEl) fileNameEl.textContent = file.name;

        const readerUrl = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
          const w = img.naturalWidth;
          const h = img.naturalHeight;
          const targetRatio = recW > 0 && recH > 0 ? recW / recH : 1;
          const actualRatio = h > 0 ? w / h : 1;
          const ratioDiff = Math.abs(actualRatio - targetRatio) / targetRatio;

          let tone = 'good';
          let badgeText = 'Great fit for container';
          let advice = `Matches the recommended ${recW} × ${recH} px framing.`;

          if ((minW > 0 && w < minW) || (minH > 0 && h < minH)) {
            tone = 'warn';
            badgeText = 'Resolution too small';
            advice = `Uploaded image is ${w} × ${h} px. Use at least ${minW} × ${minH} px (recommended ${recW} × ${recH} px) so it stays sharp.`;
          } else if (ratioDiff > 0.22) {
            tone = 'warn';
            badgeText = 'Edges will be cropped';
            advice = `Aspect ratio differs from ${recW} × ${recH} px. The sides or top/bottom will be cropped to fill the frame.`;
          }

          previewWrap.replaceChildren();
          const frame = document.createElement('div');
          frame.className = 'upload-preview-frame';
          frame.style.aspectRatio = `${recW} / ${recH}`;
          const previewImg = document.createElement('img');
          previewImg.src = readerUrl;
          previewImg.alt = 'Selected thumbnail preview';
          frame.append(previewImg);

          const meta = document.createElement('div');
          meta.className = 'upload-preview-meta';
          const dim = document.createElement('strong');
          dim.textContent = `Detected size: ${w} × ${h} px`;
          const badge = document.createElement('span');
          badge.className = `upload-fit-badge upload-fit-${tone}`;
          badge.textContent = badgeText;
          const note = document.createElement('small');
          note.textContent = advice;
          const sizeNote = document.createElement('small');
          sizeNote.className = 'upload-file-size';
          sizeNote.textContent = `${(file.size / 1024).toFixed(0)} KB · ${file.type.replace('image/', '').toUpperCase()}`;

          meta.append(dim, badge, note, sizeNote);
          previewWrap.append(frame, meta);
          previewWrap.hidden = false;
        };
        img.onerror = () => {
          URL.revokeObjectURL(readerUrl);
          previewWrap.hidden = true;
        };
        img.src = readerUrl;
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initUploadPreviews);
  } else {
    initUploadPreviews();
  }
})();
