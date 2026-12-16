(() => {
  const baseMockupImg = document.getElementById('base-mockup-img');
  const mockupStage = document.getElementById('mockup-stage');
  const printArea = document.getElementById('print-area');
  const textInput = document.getElementById('custom-text-input');
  const previewText = document.getElementById('preview-text');
  const colorInput = document.getElementById('text-color-input');
  const sizeRange = document.getElementById('font-size-range');
  const sizeLabel = document.getElementById('font-size-label');
  const fileInput = document.getElementById('artwork-file-input');
  const previewArtwork = document.getElementById('preview-artwork');
  const uploadStatus = document.getElementById('upload-status');
  const designPathInput = document.getElementById('uploaded-design-path');
  const variantSelect = document.getElementById('variant-select');
  const displayPrice = document.getElementById('display-price');
  const form = document.getElementById('customizer-form');
  const feedback = document.getElementById('form-feedback');

  function formatIdr(amount) {
    const rounded = Math.round(Number(amount) || 0);
    return 'Rp ' + rounded.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function setMessage(text, isError) {
    if (!feedback) return;
    feedback.textContent = text;
    feedback.classList.remove('hidden', 'bg-burgundy/10', 'text-burgundy', 'border', 'border-burgundy/30', 'bg-cream', 'text-espresso', 'border-gold');
    feedback.classList.add(
      'border',
      isError ? 'bg-burgundy/10' : 'bg-cream',
      isError ? 'text-burgundy' : 'text-espresso',
      isError ? 'border-burgundy/30' : 'border-gold'
    );
  }

  // Print area coordinates as percentages of the mockup image itself.
  const DEFAULT_PRINT_AREA = { top: 25, left: 30, width: 40, height: 40 };
  const PRINT_AREAS = {
    't-shirt.png': { top: 22, left: 31, width: 33, height: 44 },
    't-shirt_black.png': { top: 22, left: 31, width: 33, height: 44 },
    'hoodie.jpg': { top: 40, left: 34, width: 32, height: 36 },
    'hoodie_black.jpg': { top: 40, left: 34, width: 32, height: 36 },
    'hoodie_grey.jpg': { top: 40, left: 34, width: 32, height: 36 },
    'totebag.png': { top: 52, left: 26, width: 50, height: 36 },
    'mug.jpg': { top: 26, left: 21, width: 40, height: 48 },
  };

  function getPrintAreaForSrc(src) {
    if (!src) return DEFAULT_PRINT_AREA;
    const clean = src.split('?')[0].split('#')[0];
    const filename = clean.substring(clean.lastIndexOf('/') + 1).toLowerCase();
    return PRINT_AREAS[filename] || DEFAULT_PRINT_AREA;
  }

  function applyPrintArea(imagePath) {
    if (!printArea || !baseMockupImg) return;
    const src = imagePath || baseMockupImg.getAttribute('src') || baseMockupImg.currentSrc || '';
    const box = getPrintAreaForSrc(src);

    // Map percentages to the rendered image bounds inside #mockup-stage (handles non-square images too).
    const stageW = mockupStage ? mockupStage.clientWidth : baseMockupImg.clientWidth;
    const stageH = mockupStage ? mockupStage.clientHeight : baseMockupImg.clientHeight;
    const natW = baseMockupImg.naturalWidth;
    const natH = baseMockupImg.naturalHeight;

    if (stageW > 0 && stageH > 0 && natW > 0 && natH > 0) {
      const scale = Math.min(stageW / natW, stageH / natH);
      const renderedW = natW * scale;
      const renderedH = natH * scale;
      const offsetX = (stageW - renderedW) / 2;
      const offsetY = (stageH - renderedH) / 2;

      printArea.style.left = `${offsetX + (box.left / 100) * renderedW}px`;
      printArea.style.top = `${offsetY + (box.top / 100) * renderedH}px`;
      printArea.style.width = `${(box.width / 100) * renderedW}px`;
      printArea.style.height = `${(box.height / 100) * renderedH}px`;
      return;
    }

    printArea.style.left = `${box.left}%`;
    printArea.style.top = `${box.top}%`;
    printArea.style.width = `${box.width}%`;
    printArea.style.height = `${box.height}%`;
  }

  function refreshVariant() {
    if (!variantSelect) return;
    const opt = variantSelect.options[variantSelect.selectedIndex];

    if (displayPrice) {
      const price = opt ? parseInt(opt.dataset.price || '0', 10) || 0 : 0;
      displayPrice.textContent = formatIdr(price);
      displayPrice.dataset.unitPrice = String(price);
    }

    let nextImg = '';
    if (baseMockupImg && opt) {
      nextImg = opt.dataset.image || baseMockupImg.dataset.defaultImage || '';
      if (nextImg) {
        baseMockupImg.src = nextImg;
      }
    }
    applyPrintArea(nextImg);
  }

  if (textInput && previewText) {
    textInput.addEventListener('input', () => {
      previewText.textContent = textInput.value;
    });
  }

  if (colorInput && previewText) {
    colorInput.addEventListener('input', () => {
      previewText.style.color = colorInput.value;
    });
  }

  if (sizeRange && previewText && sizeLabel) {
    sizeRange.addEventListener('input', () => {
      const px = parseInt(sizeRange.value, 10) || 18;
      previewText.style.fontSize = `${px}px`;
      sizeLabel.textContent = `${px}px`;
    });
  }

  if (baseMockupImg) {
    baseMockupImg.addEventListener('load', () => applyPrintArea());
    window.addEventListener('resize', () => applyPrintArea());
  }

  if (variantSelect) {
    variantSelect.addEventListener('change', refreshVariant);
    refreshVariant();
  } else {
    applyPrintArea();
  }

  if (fileInput) {
    fileInput.addEventListener('change', async () => {
      const file = fileInput.files && fileInput.files[0];
      if (!file) return;

      if (previewArtwork) {
        previewArtwork.src = URL.createObjectURL(file);
        previewArtwork.classList.remove('hidden');
      }

      if (uploadStatus) {
        uploadStatus.textContent = 'Uploading artwork...';
      }

      const body = new FormData();
      body.append('design', file);
      const csrfField = form ? form.querySelector('input[name="csrf_token"]') : null;
      if (csrfField) {
        body.append('csrf_token', csrfField.value);
      }

      try {
        const res = await fetch('api/upload_design.php', { method: 'POST', body });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          throw new Error(data.error || 'Upload failed.');
        }
        if (designPathInput) {
          designPathInput.value = data.design_path || '';
        }
        if (uploadStatus) {
          uploadStatus.textContent = 'Artwork uploaded.';
        }
      } catch (err) {
        if (designPathInput) {
          designPathInput.value = '';
        }
        if (uploadStatus) {
          uploadStatus.textContent = err instanceof Error ? err.message : 'Upload error.';
        }
      }
    });
  }

  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(form);
      fd.append('action', 'add');

      try {
        const res = await fetch(form.action, { method: 'POST', body: fd });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          throw new Error(data.error || 'Unable to add item.');
        }
        setMessage('Added item to cart.', false);
      } catch (err) {
        setMessage(err instanceof Error ? err.message : 'Error adding item.', true);
      }
    });
  }
})();