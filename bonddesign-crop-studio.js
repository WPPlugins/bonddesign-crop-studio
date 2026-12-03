(() => {
  const attachmentInput = document.querySelector("#crop-attachment-id");
  const chooseMediaButton = document.querySelector("#crop-choose-media");
  const loadButton = document.querySelector("#crop-load");
  const saveButton = document.querySelector("#crop-save");
  const sizeSelect = document.querySelector("#crop-size");
  const image = document.querySelector("#crop-image");
  const status = document.querySelector("#crop-status");
  const cropData = document.querySelector("#crop-data");
  const preview = document.querySelector("#crop-preview");
  const selectedCard = document.querySelector("#crop-selected");
  const selectedThumb = document.querySelector("#crop-selected-thumb");
  const selectedTitle = document.querySelector("#crop-selected-title");
  const selectedMeta = document.querySelector("#crop-selected-meta");
  const selectedEdit = document.querySelector("#crop-selected-edit");

  if (!attachmentInput || !loadButton || !saveButton || !sizeSelect || !image) {
    return;
  }

  const { __ } = window.wp.i18n;
  const restoreButton = document.querySelector('#crop-reset');
  let loadedId = 0;
  let sequence = 0;
  let cropper = null;
  let loadedCrops = {};
  let mediaFrame = null;

  const setStatus = (message, type = "info") => {
    status.replaceChildren();
    if (!message) return;
    const notice = document.createElement("div");
    notice.className = "notice notice-" + type + " inline";
    const text = document.createElement("p");
    text.textContent = message;
    notice.append(text);
    status.append(notice);
  };

  const getThumbUrl = (attachment) => {
    const sizes = attachment?.sizes || {};

    return (
      sizes.thumbnail?.url ||
      sizes.medium?.url ||
      attachment?.thumbnailUrl ||
      attachment?.icon ||
      attachment?.url ||
      ""
    );
  };

  const getEditUrl = (attachmentId) =>
    `${bdmcEditor.adminUrl || ""}post.php?post=${attachmentId}&action=edit`;

  const updateSelectedImage = (attachment) => {
    if (!attachment?.id || !selectedCard) {
      return;
    }

    attachmentInput.value = attachment.id;
    selectedCard.classList.add("is-visible");

    if (selectedThumb) {
      selectedThumb.src = getThumbUrl(attachment);
    }

    if (selectedTitle) {
      selectedTitle.textContent = attachment.title || attachment.filename || __("Image", "bonddesign-crop-studio");
    }

    if (selectedMeta) {
      const dimensions =
        attachment.width && attachment.height
          ? ` · ${attachment.width}×${attachment.height}`
          : "";
      selectedMeta.textContent = `ID ${attachment.id}${dimensions}`;
    }

    if (selectedEdit) {
      selectedEdit.href = attachment.editUrl || getEditUrl(attachment.id);
      selectedEdit.style.display = "";
    }
  };

  const openMediaFrame = () => {
    if (!window.wp?.media) {
      setStatus(__("WordPress media library is not available.", "bonddesign-crop-studio"), "error");
      return;
    }

    if (!mediaFrame) {
      mediaFrame = window.wp.media({
        title: __("Select image", "bonddesign-crop-studio"),
        button: {
          text: __("Use this image", "bonddesign-crop-studio"),
        },
        library: {
          type: "image",
        },
        multiple: false,
      });

      mediaFrame.on("select", () => {
        const attachment = mediaFrame.state().get("selection").first()?.toJSON();
        if (!attachment?.id) {
          return;
        }

        updateSelectedImage(attachment);
        loadImage();
      });
    }

    mediaFrame.open();
  };

  const getSelectedSize = () => {
    const option = sizeSelect.options[sizeSelect.selectedIndex];
    if (!option) return {name: "", width: 0, height: 0};

    return {
      name: sizeSelect.value,
      width: Number(option.dataset.width || 0),
      height: Number(option.dataset.height || 0),
    };
  };

  let selection;
  let cropImage;
  let canvas;
  let resizeObserver;
  let ready = false;
  let lastRect;

  // The selection is in canvas pixels. WordPress stores original-image pixels.
  const imageBounds = () => {
    const box = cropImage.getBoundingClientRect();
    const origin = canvas.getBoundingClientRect();
    return { x: box.left - origin.left, y: box.top - origin.top, width: box.width, height: box.height };
  };

  const contains = (outer, inner) =>
    inner.x >= outer.x - 0.01 && inner.y >= outer.y - 0.01 &&
    inner.x + inner.width <= outer.x + outer.width + 0.01 &&
    inner.y + inner.height <= outer.y + outer.height + 0.01;

  const readRect = () => {
    const bounds = imageBounds();
    const scale = image.naturalWidth / bounds.width;
    const x = Math.max(0, Math.round((selection.x - bounds.x) * scale));
    const y = Math.max(0, Math.round((selection.y - bounds.y) * scale));
    return {
      x, y,
      width: Math.min(image.naturalWidth - x, Math.round(selection.width * scale)),
      height: Math.min(image.naturalHeight - y, Math.round(selection.height * scale)),
    };
  };

  const updateCropData = () => {
    if (!ready) return;
    lastRect = readRect();
    cropData.textContent = JSON.stringify(lastRect, null, 2);
  };

  const positionSelection = (saved) => {
    const size = getSelectedSize();
    const ratio = size.width / size.height;
    ready = false;
    cropImage.$center("contain");
    const bounds = imageBounds();
    const scale = bounds.width / image.naturalWidth;
    const width = Math.min(bounds.width, bounds.height * ratio) * 0.85;
    const height = width / ratio;
    selection.aspectRatio = ratio;
    selection.$change(
      saved ? bounds.x + saved.x * scale : bounds.x + (bounds.width - width) / 2,
      saved ? bounds.y + saved.y * scale : bounds.y + (bounds.height - height) / 2,
      saved ? saved.width * scale : width,
      saved ? saved.height * scale : height,
    );
    ready = true;
    updateCropData();
  };

  const applySize = () => {
    if (ready) positionSelection(loadedCrops[getSelectedSize().name]);
  };

  const initCropper = async () => {
    const ticket = sequence;
    try {
      if (!getSelectedSize().name) {
        setStatus(__("No fixed image sizes are registered.", "bonddesign-crop-studio"), "error");
        return;
      }
      const api = window.Cropper;
      cropper = new api.Cropper(image, {
        template: api.DEFAULT_TEMPLATE.replace("rotatable scalable skewable", "scalable")
          .replace('initial-coverage="0.5"', "")
          .replace('action="select"', 'action="move"'),
      });
      canvas = cropper.getCropperCanvas();
      cropImage = cropper.getCropperImage();
      selection = cropper.getCropperSelection();
      selection.precise = true;
      selection.id = "bdmc-selection";
      const ratio = image.naturalWidth / image.naturalHeight;
      canvas.style.aspectRatio = String(ratio);
      canvas.style.width = `min(100%, ${720 * ratio}px)`;
      await cropImage.$ready();
      if (ticket !== sequence) return;
      positionSelection(loadedCrops[getSelectedSize().name]);
      const viewer = document.createElement("cropper-viewer");
      viewer.setAttribute("selection", "#bdmc-selection");
      preview.replaceChildren(viewer);
      selection.addEventListener("change", (event) => {
        if (ready && !contains(imageBounds(), event.detail)) event.preventDefault();
        else queueMicrotask(updateCropData);
      });
      cropImage.addEventListener("change", (event) => {
        if (ready && !contains(event.detail, selection)) event.preventDefault();
        else queueMicrotask(updateCropData);
      });
      let canvasWidth = canvas.clientWidth;
      resizeObserver = new ResizeObserver(() => {
        if (ready && canvas.clientWidth !== canvasWidth) {
          canvasWidth = canvas.clientWidth;
          positionSelection(lastRect);
        }
      });
      resizeObserver.observe(canvas);
    } catch {
      if (ticket === sequence) {
        ready = false;
        setStatus(__("The crop editor could not be loaded.", "bonddesign-crop-studio"), "error");
      }
    }
  };

  const request = async (action, data) => {
    const body = new FormData();

    body.append("action", action);
    body.append("nonce", bdmcEditor.nonce);

    Object.entries(data).forEach(([key, value]) => {
      body.append(key, value);
    });

    const response = await fetch(bdmcEditor.ajaxUrl, {
      method: "POST",
      body,
      credentials: "same-origin",
    });

    return response.json();
  };

  const loadImage = async () => {
    const attachmentId = Number(attachmentInput.value || 0);

    const ticket = ++sequence;
    loadedId = 0;
    ready = false;
    resizeObserver?.disconnect();
    preview.replaceChildren();
    cropData.textContent = "";
    if (cropper) {
      cropper.destroy();
      cropper = null;
    }
    if (!attachmentId) {
      setStatus(__("Choose an image first.", "bonddesign-crop-studio"), "error");
      return;
    }

    setStatus(__("Loading image...", "bonddesign-crop-studio"));

    try {
      const result = await request("bdmc_load", {
        attachment_id: attachmentId,
      });

      if (ticket !== sequence) return;
      if (!result.success) {
        setStatus(result.data?.message || __("Image loading failed.", "bonddesign-crop-studio"), "error");
        return;
      }

      loadedCrops = result.data.crops || {};
      updateSelectedImage(result.data.attachment);

      image.onload = () => {
        if (ticket !== sequence) return;
        loadedId = attachmentId;
        initCropper();
      };
      image.src = result.data.url;

      setStatus(__("Image loaded.", "bonddesign-crop-studio"), "success");
    } catch (error) {
      setStatus(__("Image loading failed.", "bonddesign-crop-studio"), "error");
    }
  };

  loadButton.addEventListener("click", loadImage);
  chooseMediaButton?.addEventListener("click", openMediaFrame);
  sizeSelect.addEventListener("change", applySize);

  saveButton.addEventListener("click", async () => {
    if (!ready) {
      setStatus(__("Load image first.", "bonddesign-crop-studio"), "error");
      return;
    }

    const attachmentId = Number(attachmentInput.value || 0);
    if (!loadedId || loadedId !== attachmentId) {
      setStatus(__("Load the selected image first.", "bonddesign-crop-studio"), "error");
      return;
    }
    const size = getSelectedSize();
    const data = readRect();

    setStatus(__("Saving crop...", "bonddesign-crop-studio"));

    try {
      const result = await request("bdmc_save", {
        attachment_id: attachmentId,
        size_name: size.name,
        x: data.x,
        y: data.y,
        width: data.width,
        height: data.height,
      });

      if (!result.success) {
        setStatus(result.data?.message || __("Crop saving failed.", "bonddesign-crop-studio"), "error");
        return;
      }

      if (loadedId !== attachmentId) return;
      loadedCrops[size.name] = result.data.crop;

      setStatus(__("Crop saved.", "bonddesign-crop-studio"), "success");
      const link = document.createElement("a");
      link.href = result.data.url;
      link.target = "_blank";
      link.rel = "noopener";
      link.textContent = __("Open generated image", "bonddesign-crop-studio");
      status.querySelector("p").append(" ", link);
    } catch (error) {
      setStatus(__("Crop saving failed.", "bonddesign-crop-studio"), "error");
    }
  });

  restoreButton.addEventListener("click", async () => {
    const id = loadedId;
    if (!id || id !== Number(attachmentInput.value) || !ready) return;
    const size = getSelectedSize();
    try {
      const result = await request("bdmc_restore", { attachment_id: id, size_name: size.name });
      if (id !== loadedId) return;
      if (!result.success) {
        setStatus(result.data?.message || __("Restore failed.", "bonddesign-crop-studio"), "error");
        return;
      }
      delete loadedCrops[size.name];
      applySize();
      setStatus(__("Default crop restored.", "bonddesign-crop-studio"), "success");
    } catch {
      setStatus(__("Restore failed.", "bonddesign-crop-studio"), "error");
    }
  });

  if (Number(attachmentInput.value || 0)) {
    loadImage();
  }
})();
