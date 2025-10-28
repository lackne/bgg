// DOM Elements
const uploadArea = document.getElementById('uploadArea');
const fileInput = document.getElementById('fileInput');
const uploadSection = document.getElementById('uploadSection');
const originalSection = document.getElementById('originalSection');
const originalImage = document.getElementById('originalImage');
const originalFilename = document.getElementById('originalFilename');
const firstPromptSection = document.getElementById('firstPromptSection');
const firstPrompt = document.getElementById('firstPrompt');
const firstSendBtn = document.getElementById('firstSendBtn');
const loading = document.getElementById('loading');
const errorMessage = document.getElementById('errorMessage');
const successMessage = document.getElementById('successMessage');
const iterationsContainer = document.getElementById('iterationsContainer');
const newEditBtn = document.getElementById('newEditBtn');

// State
let selectedFile = null;
let originalImagePath = null;
let iterationCount = 0;
let iterations = [];

// Upload Area Click
uploadArea.addEventListener('click', () => {
    if (!selectedFile) {
        fileInput.click();
    }
});

// File Selection
fileInput.addEventListener('change', (e) => {
    if (e.target.files.length > 0) {
        handleFileSelect(e.target.files[0]);
    }
});

// Drag & Drop
uploadArea.addEventListener('dragover', (e) => {
    e.preventDefault();
    uploadArea.classList.add('dragging');
});

uploadArea.addEventListener('dragleave', () => {
    uploadArea.classList.remove('dragging');
});

uploadArea.addEventListener('drop', (e) => {
    e.preventDefault();
    uploadArea.classList.remove('dragging');
    if (e.dataTransfer.files.length > 0) {
        handleFileSelect(e.dataTransfer.files[0]);
    }
});

function handleFileSelect(file) {
    selectedFile = file;
    
    const reader = new FileReader();
    reader.onload = (e) => {
        originalImage.src = e.target.result;
        originalFilename.textContent = file.name;
        
        uploadSection.classList.add('hidden');
        originalSection.classList.remove('hidden');
        firstPromptSection.classList.remove('hidden');
    };
    reader.readAsDataURL(file);
}

// First Send Button
firstSendBtn.addEventListener('click', async () => {
    const prompt = firstPrompt.value.trim();
    
    if (!selectedFile) {
        showError('Bitte wähle zuerst ein Bild aus!');
        return;
    }
    
    if (!prompt) {
        showError('Bitte gib einen Prompt ein!');
        return;
    }

    const iteration = {
        number: ++iterationCount,
        prompt: prompt,
        inputImage: originalImage.src,
        inputImagePath: null,
        timestamp: new Date().toLocaleString('de-DE')
    };

    await processImage(iteration, selectedFile);
});

async function processImage(iteration, imageFile) {
    errorMessage.style.display = 'none';
    successMessage.style.display = 'none';
    loading.style.display = 'block';
    firstSendBtn.disabled = true;

    const formData = new FormData();
    formData.append('image', imageFile);
    formData.append('prompt', iteration.prompt);

    try {
        const response = await fetch('process.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        if (result.success) {
            iteration.inputImagePath = result.original;
            iteration.outputImagePath = result.result;
            iteration.description = result.description || '';
            
            iterations.push(iteration);
            
            if (!originalImagePath) {
                originalImagePath = result.original;
            }
            
            displayIteration(iteration);
            
            successMessage.textContent = '✔ Bild erfolgreich bearbeitet!';
            successMessage.style.display = 'block';
            
            firstPromptSection.classList.add('hidden');
            newEditBtn.classList.remove('hidden');
        } else {
            showError('Fehler: ' + result.error);
        }
    } catch (error) {
        showError('Fehler beim Verarbeiten: ' + error.message);
    }

    loading.style.display = 'none';
    firstSendBtn.disabled = false;
}

function displayIteration(iteration) {
    const iterationDiv = document.createElement('div');
    iterationDiv.className = 'iteration-section';
    iterationDiv.id = `iteration-${iteration.number}`;
    
    iterationDiv.innerHTML = `
        <div class="iteration-header">
            <span class="iteration-number">🔄 Bearbeitung ${iteration.number}</span>
            <span class="iteration-time">${iteration.timestamp}</span>
        </div>
        
        <div class="prompt-section">
            <label>✏️ Verwendeter Prompt:</label>
            <div class="prompt-display">${escapeHtml(iteration.prompt)}</div>
        </div>
        
        <div class="comparison-slider" id="slider-${iteration.number}">
            <div class="img-wrapper">
                <img class="img-after" src="${iteration.outputImagePath}" alt="Nach Bearbeitung">
                <div class="img-before" id="before-${iteration.number}">
                    <img src="${iteration.inputImage || iteration.inputImagePath}" alt="Vor Bearbeitung">
                </div>
                <div class="slider-handle" id="handle-${iteration.number}"></div>
            </div>
            <div class="slider-labels">
                <span class="label-before">◀ Vorher</span>
                <span class="label-after">Nachher ▶</span>
            </div>
        </div>
        
        ${iteration.description ? `<div class="description">${escapeHtml(iteration.description)}</div>` : ''}
        
        <div style="text-align: center;">
            <button class="annotate-btn" onclick="openAnnotateEditor(${iteration.number})">
                ✏️ Annotate & Edit
            </button>
            <button class="upscale-btn" onclick="upscaleImage(${iteration.number})" id="upscale-btn-${iteration.number}">
                ⬆️ Upscale (2x)
            </button>
            <a href="${iteration.outputImagePath}" class="download-btn" download>💾 Download</a>
        </div>
        
        <div class="upscale-result-${iteration.number}" style="display:none; margin-top: 20px;">
            <h3 style="color: #667eea; margin-bottom: 15px;">🎯 Upscaled Version (2x)</h3>
            <div style="text-align: center;">
                <img src="" alt="Upscaled" style="max-width: 100%; border-radius: 10px; box-shadow: 0 5px 20px rgba(0,0,0,0.15);">
                <div style="margin-top: 15px;">
                    <a href="" class="download-btn" download>💾 Upscaled Download</a>
                </div>
            </div>
        </div>
        
        <div class="continue-section-${iteration.number}" style="display:none; margin-top: 20px;">
            <div class="prompt-section">
                <label>✏️ Weiter bearbeiten:</label>
                <textarea class="prompt-input" id="continuePrompt-${iteration.number}" placeholder="Neuer Prompt..."></textarea>
            </div>
            <button class="send-btn" onclick="sendContinue(${iteration.number})">🚀 Send</button>
        </div>
        
        <button class="continue-btn" onclick="showContinuePrompt(${iteration.number})">➕ Weiter bearbeiten</button>
    `;
    
    iterationsContainer.appendChild(iterationDiv);
    initSlider(iteration.number);
    
    setTimeout(() => {
        iterationDiv.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 100);
}

function initSlider(iterationNumber) {
    const slider = document.getElementById(`slider-${iterationNumber}`);
    const before = document.getElementById(`before-${iterationNumber}`);
    const handle = document.getElementById(`handle-${iterationNumber}`);
    const wrapper = slider.querySelector('.img-wrapper');
    
    let isDragging = false;
    const afterImg = slider.querySelector('.img-after');
    const beforeImg = before.querySelector('img');
    
    afterImg.onload = () => {
        beforeImg.style.width = wrapper.offsetWidth + 'px';
    };
    
    if (afterImg.complete) {
        beforeImg.style.width = wrapper.offsetWidth + 'px';
    }
    
    function updateSlider(x) {
        const rect = slider.getBoundingClientRect();
        let position = ((x - rect.left) / rect.width) * 100;
        position = Math.max(0, Math.min(100, position));
        before.style.width = position + '%';
        handle.style.left = position + '%';
    }
    
    handle.addEventListener('mousedown', () => { isDragging = true; });
    document.addEventListener('mousemove', (e) => { if (isDragging) updateSlider(e.clientX); });
    document.addEventListener('mouseup', () => { isDragging = false; });
    slider.addEventListener('click', (e) => { if (e.target !== handle) updateSlider(e.clientX); });
    
    handle.addEventListener('touchstart', (e) => { isDragging = true; e.preventDefault(); });
    document.addEventListener('touchmove', (e) => { if (isDragging) updateSlider(e.touches[0].clientX); });
    document.addEventListener('touchend', () => { isDragging = false; });
    
    updateSlider(slider.getBoundingClientRect().left + (slider.offsetWidth / 2));
}

window.showContinuePrompt = function(iterationNumber) {
    const continueSection = document.querySelector(`.continue-section-${iterationNumber}`);
    const continueBtn = document.querySelector(`#iteration-${iterationNumber} .continue-btn`);
    continueSection.style.display = 'block';
    continueBtn.style.display = 'none';
    document.getElementById(`continuePrompt-${iterationNumber}`).focus();
};

window.sendContinue = async function(iterationNumber) {
    const promptInput = document.getElementById(`continuePrompt-${iterationNumber}`);
    const prompt = promptInput.value.trim();
    
    if (!prompt) {
        showError('Bitte gib einen Prompt ein!');
        return;
    }
    
    loading.style.display = 'block';
    
    const previousIteration = iterations[iterationNumber - 1];
    const newIteration = {
        number: ++iterationCount,
        prompt: prompt,
        inputImage: previousIteration.outputImagePath,
        inputImagePath: previousIteration.outputImagePath,
        timestamp: new Date().toLocaleString('de-DE')
    };
    
    const response = await fetch(previousIteration.outputImagePath);
    const blob = await response.blob();
    const file = new File([blob], 'continue.png', { type: 'image/png' });
    
    await processImage(newIteration, file);
};

window.upscaleImage = async function(iterationNumber) {
    const upscaleBtn = document.getElementById(`upscale-btn-${iterationNumber}`);
    const resultDiv = document.querySelector(`.upscale-result-${iterationNumber}`);
    const iteration = iterations[iterationNumber - 1];
    
    if (!iteration) {
        showError('Iteration nicht gefunden');
        return;
    }
    
    upscaleBtn.disabled = true;
    upscaleBtn.textContent = '⏳ Upscaling...';
    loading.style.display = 'block';
    
    try {
        const response = await fetch('upscale.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ image_path: iteration.outputImagePath })
        });
        
        const result = await response.json();
        
        if (result.success) {
            const img = resultDiv.querySelector('img');
            const downloadLink = resultDiv.querySelector('a');
            img.src = result.upscaled_url;
            downloadLink.href = result.upscaled_url;
            resultDiv.style.display = 'block';
            
            successMessage.textContent = '✔ Bild hochskaliert auf 2x!';
            successMessage.style.display = 'block';
            upscaleBtn.textContent = '✔ Upscaled!';
            
            setTimeout(() => {
                resultDiv.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 100);
        } else {
            showError('Upscale Fehler: ' + result.error);
            upscaleBtn.disabled = false;
            upscaleBtn.textContent = '⬆️ Upscale (2x)';
        }
    } catch (error) {
        showError('Fehler: ' + error.message);
        upscaleBtn.disabled = false;
        upscaleBtn.textContent = '⬆️ Upscale (2x)';
    }
    
    loading.style.display = 'none';
};

window.openAnnotateEditor = function(iterationNumber) {
    const iteration = iterations.find(it => it.number === iterationNumber);
    
    if (!iteration || !iteration.outputImagePath) {
        alert('Bild nicht gefunden');
        return;
    }
    
    window.open(
        'annotate.php?image=' + encodeURIComponent(iteration.outputImagePath),
        'annotate_editor',
        'width=1600,height=900'
    );
    
    window.addEventListener('message', function(event) {
        if (event.data.type === 'annotate_complete') {
            const newIteration = {
                number: ++iterationCount,
                prompt: 'Edited with annotations',
                inputImage: iteration.outputImagePath,
                inputImagePath: iteration.outputImagePath,
                outputImagePath: event.data.resultUrl,
                timestamp: new Date().toLocaleString('de-DE'),
                description: 'Annotated edits applied'
            };
            
            iterations.push(newIteration);
            displayIteration(newIteration);
            
            successMessage.textContent = '✔ Annotations erfolgreich angewendet!';
            successMessage.style.display = 'block';
            setTimeout(() => { successMessage.style.display = 'none'; }, 5000);
        }
    });
};

function showError(message) {
    errorMessage.textContent = '✗ ' + message;
    errorMessage.style.display = 'block';
    setTimeout(() => { errorMessage.style.display = 'none'; }, 5000);
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

newEditBtn.addEventListener('click', () => {
    location.reload();
});