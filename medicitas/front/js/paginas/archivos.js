const ALLOWED_TYPES = ["application/pdf", "image/jpeg", "image/png"];
const MAX_FILE_SIZE = 2 * 1024 * 1024;

const dropZone = document.getElementById("drop-zone");
const fileInput = document.getElementById("file-input");
const fileError = document.getElementById("file-error");
const filePreview = document.getElementById("file-preview");
const uploadButton = document.getElementById("upload-button");
const filesList = document.getElementById("files-list");

let pendingFile = null;
let currentPatientId = null;
let canModifyFiles = false;

function getFileIcon(type) {
  if (type === "application/pdf") {
    return `<b class="patients-file-icon patients-file-icon-pdf">PDF</b>`;
  }
  return `<b class="patients-file-icon patients-file-icon-pdf">IMG</b>`;
}

async function renderFiles() {
  filesList.innerHTML = "<li>Cargando…</li>";

  let files;
  try {
    files = await Api.files.list(currentPatientId);
  } catch (error) {
    filesList.innerHTML = `<li>${escapeHtml(error.message)}</li>`;
    return;
  }

  filesList.innerHTML = "";

  if (files.length === 0) {
    filesList.innerHTML = "<li>Este paciente no tiene archivos.</li>";
    return;
  }

  files.forEach((file) => {
    let buttons = `<a class="patients-button-link" href="${Api.files.downloadUrl(file.id)}" download>Descargar</a>`;

    if (canModifyFiles) {
      buttons += `<button type="button" class="patients-button-danger" data-action="delete" data-id="${file.id}" data-name="${escapeHtml(file.name)}">Eliminar</button>`;
    }

    filesList.innerHTML += `<li class="patients-file">${getFileIcon(file.type)}<span>${escapeHtml(file.name)}</span> ${buttons}</li>`;
  });
}

function clearPreview() {
  pendingFile = null;
  fileInput.value = "";
  filePreview.innerHTML = "";
  uploadButton.disabled = true;
}

function openFiles(patient, canModify) {
  currentPatientId = patient.id;
  canModifyFiles = canModify;

  document.getElementById("files-patient-name").textContent = `${patient.firstName} ${patient.lastName}`;
  document.getElementById("files-hint").hidden = true;
  document.getElementById("files-panel").hidden = false;
  document.getElementById("upload-section").hidden = !canModify;

  fileError.textContent = "";
  clearPreview();
  renderFiles();
}

function closeFiles() {
  currentPatientId = null;
  document.getElementById("files-hint").hidden = false;
  document.getElementById("files-panel").hidden = true;
}

function chooseFile(file) {
  clearPreview();
  fileError.textContent = "";

  if (!ALLOWED_TYPES.includes(file.type)) {
    fileError.textContent = `"${file.name}" no es válido: solo se aceptan PDF, JPG o PNG.`;
    return;
  }

  if (file.size > MAX_FILE_SIZE) {
    const megabytes = (file.size / 1024 / 1024).toFixed(1);
    fileError.textContent = `"${file.name}" pesa ${megabytes} MB y el máximo es 2 MB.`;
    return;
  }

  const reader = new FileReader();

  reader.addEventListener("load", () => {
    pendingFile = file;

    let preview = getFileIcon(file.type);
    if (file.type !== "application/pdf") {
      preview = `<img class="patients-file-icon" src="${reader.result}" alt="">`;
    }

    filePreview.innerHTML = `<div class="patients-file">${preview}<span>${escapeHtml(file.name)}</span></div>`;
    uploadButton.disabled = false;
  });

  reader.readAsDataURL(file);
}

fileInput.addEventListener("change", () => {
  if (fileInput.files.length > 0) {
    chooseFile(fileInput.files[0]);
  }
});

// drag & drop: sin preventDefault el navegador abre el archivo
dropZone.addEventListener("dragover", (event) => {
  event.preventDefault();
  dropZone.classList.add("is-dragging");
});

dropZone.addEventListener("dragleave", () => {
  dropZone.classList.remove("is-dragging");
});

dropZone.addEventListener("drop", (event) => {
  event.preventDefault();
  dropZone.classList.remove("is-dragging");

  if (event.dataTransfer.files.length > 0) {
    chooseFile(event.dataTransfer.files[0]);
  }
});

uploadButton.addEventListener("click", async () => {
  uploadButton.disabled = true;

  try {
    await Api.files.upload(currentPatientId, pendingFile);
  } catch (error) {
    fileError.textContent = error.message;
    uploadButton.disabled = false;
    return;
  }

  clearPreview();
  renderFiles();
  loadPatients();
});

filesList.addEventListener("click", async (event) => {
  if (event.target.dataset.action !== "delete") {
    return;
  }

  if (!confirm(`¿Eliminar el archivo "${event.target.dataset.name}"?`)) {
    return;
  }

  try {
    await Api.files.remove(Number(event.target.dataset.id));
  } catch (error) {
    fileError.textContent = error.message;
    return;
  }

  renderFiles();
  loadPatients();
});
