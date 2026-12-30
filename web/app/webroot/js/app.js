let cropper = null;

// CsrfProtectionMiddleware is active: every POST must carry the token
// the /cropper page exposes in its csrf-token meta tag.
function csrfHeaders() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? {'X-CSRF-Token': meta.content} : {};
}

const fileInput = document.getElementById('fileInput');
const image = document.getElementById('cropImage');
const pagesContainer = document.getElementById('pages');
const resetBtn = document.getElementById('resetBtn');
const rotateBtn = document.getElementById('rotateBtn');
const exportBtn = document.getElementById('exportBtn');

// Zone de drop = tout le workspace
const dropZone = document.querySelector('.canvas-panel') || document.body;

fileInput.addEventListener('change', async (event) => {
    const file = event.target.files[0];
    if (file) await handleFileUpload(file);
});

// Drag & Drop
['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
    dropZone.addEventListener(eventName, preventDefaults, false);
});

['dragenter', 'dragover'].forEach(eventName => {
    dropZone.addEventListener(eventName, () => dropZone.classList.add('drag-over'), false);
});

['dragleave', 'drop'].forEach(eventName => {
    dropZone.addEventListener(eventName, () => dropZone.classList.remove('drag-over'), false);
});

dropZone.addEventListener('drop', async (e) => {
    const file = e.dataTransfer.files[0];
    if (file) await handleFileUpload(file);
});

function preventDefaults(e) {
    e.preventDefault();
    e.stopPropagation();
}


// Read a JSON response, keeping the server error detail (and the
// HTTP status) so failures are shown with their cause, not a
// generic message. Non-JSON bodies are surfaced truncated.
async function readJson(response) {
    const text = await response.text();
    try {
        return JSON.parse(text);
    } catch (e) {
        return {
            success: false,
            error: 'Réponse illisible du serveur (HTTP ' + response.status + ')',
            detail: text.slice(0, 300)
        };
    }
}

function errorText(data, response) {
    const parts = [];
    if (data && data.error) parts.push(data.error);
    if (data && data.detail) parts.push(data.detail);
    if (response && !response.ok) parts.push('HTTP ' + response.status);
    return parts.length ? parts.join(' — ') : 'erreur inconnue';
}

async function handleFileUpload(file) {
    const formData = new FormData();
    formData.append('file', file);

    try {
        const response = await fetch('/uploads/upload', {
            method: 'POST',
            headers: csrfHeaders(),
            body: formData
        });

        const data = await readJson(response);

        if (!data.success) {
            alert("Échec de l'envoi : " + errorText(data, response));
            return;
        }

        if (window.PhotoCropperHistory) {
            window.PhotoCropperHistory.record(data.pages, 'cropper-upload');
        }
        renderPages(data.pages);

        if (data.pages.length > 0) {
            loadPage(data.pages[0]);
        }
    } catch (err) {
        console.error('Upload error:', err);
        alert("Échec de l'envoi : erreur réseau ou serveur injoignable (" + err.message + ')');
    }
}

function renderPages(pages) {
    pagesContainer.innerHTML = '';

    pages.forEach((page) => {
        const img = document.createElement('img');

        img.src = page;
        img.style.width = '100%';
        img.style.cursor = 'pointer';
        img.style.border = '2px solid transparent';
        img.style.marginBottom = '0.5rem';

        img.addEventListener('click', () => {
            pagesContainer.querySelectorAll('img').forEach(i => i.style.borderColor = 'transparent');
            img.style.borderColor = '#667eea';
            loadPage(page);
        });

        pagesContainer.appendChild(img);
    });
}

function loadPage(page) {
    image.src = page;

    image.onload = () => {
        if (cropper) {
            cropper.destroy();
        }

        cropper = new Cropper(image, {
            viewMode: 1,
            autoCropArea: 1,
            movable: true,
            zoomable: true,
            scalable: true,
            rotatable: true,
            responsive: true,
            background: false,
            wheelZoomRatio: 0.1
        });
    };
}

resetBtn.addEventListener('click', () => {
    if (cropper) cropper.reset();
});

rotateBtn.addEventListener('click', () => {
    if (cropper) cropper.rotate(90);
});

exportBtn.addEventListener('click', async () => {
    if (!cropper) return;

    const canvas = cropper.getCroppedCanvas({
        maxWidth: 4096,
        maxHeight: 4096,
        imageSmoothingEnabled: true,
        imageSmoothingQuality: 'high'
    });

    canvas.toBlob(async (blob) => {
        const formData = new FormData();
        formData.append('crop', blob, 'crop.jpg');

        try {
            const response = await fetch('/uploads/save-crop', {
                method: 'POST',
            headers: csrfHeaders(),
                body: formData
            });

            const result = await readJson(response);

            if (result.success) {
                if (window.PhotoCropperHistory) {
                    window.PhotoCropperHistory.record([result.file], 'cropper-export');
                }
                window.open(result.file, '_blank');
            } else {
                alert('Échec de la sauvegarde du crop : ' + errorText(result, response));
            }
        } catch (err) {
            console.error('Export error:', err);
            alert("Échec de l'export : erreur réseau ou serveur injoignable (" + err.message + ')');
        }
    }, 'image/jpeg', 0.95);
});