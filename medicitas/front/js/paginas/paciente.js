const STATUS_NAMES = {
  pending: "Pendiente",
  arrived: "Asistió",
  attended: "Atendida",
  missed: "No asistió",
  cancelled: "Cancelada",
};

let myPatient = null;
let myAppointments = [];

const form = document.getElementById("account-form");
const formActions = document.getElementById("form-actions");
const editButton = document.getElementById("edit-button");
const message = document.getElementById("account-message");
const upcomingList = document.getElementById("upcoming-list");
const historyList = document.getElementById("history-list");
const filesList = document.getElementById("files-list");

function calculateAge(birthDate) {
  const milliseconds = Date.now() - new Date(`${birthDate}T00:00:00`);
  const years = milliseconds / (365.25 * 24 * 60 * 60 * 1000);
  return Math.floor(years);
}

// escapa el texto antes de meterlo con innerHTML (evita XSS)
function escapeHtml(text) {
  const element = document.createElement("div");
  element.textContent = text;
  return element.innerHTML;
}

function showMessage(text, isError) {
  message.textContent = text;
  message.classList.toggle("is-error", isError);
  message.hidden = false;
}

function setFormEditable(isEditable) {
  const inputs = form.querySelectorAll("input");

  inputs.forEach((input) => {
    input.disabled = !isEditable;
  });

  formActions.hidden = !isEditable;
  editButton.hidden = isEditable;
}

function fillForm() {
  const patient = myPatient;

  form.first_name.value = patient.firstName;
  form.last_name.value = patient.lastName;
  form.phone.value = patient.phone;
  form.birth_date.value = patient.birthDate;
  form.email.value = patient.email;

  document.getElementById("welcome-title").textContent = `Hola, ${patient.firstName}`;
}

function validatePatient(patient) {
  const namePattern = /^[A-Za-zÁÉÍÓÚÑáéíóúñ ]{2,}$/;
  const phonePattern = /^\d{10}$/;
  const emailPattern = /^\S+@\S+\.\S{2,}$/;
  const age = calculateAge(patient.birthDate);

  if (!namePattern.test(patient.firstName)) {
    return "Escribe un nombre válido (solo letras).";
  }

  if (!namePattern.test(patient.lastName)) {
    return "Escribe apellidos válidos (solo letras).";
  }

  if (!phonePattern.test(patient.phone)) {
    return "El teléfono debe tener 10 dígitos.";
  }

  if (isNaN(age) || age < 0 || age > 120) {
    return "Escribe una fecha de nacimiento válida.";
  }

  if (!emailPattern.test(patient.email)) {
    return "Escribe un correo válido.";
  }

  return "";
}

function renderAppointments() {
  const appointments = myAppointments;
  const upcoming = appointments.filter((item) => item.status === "pending");
  const history = appointments.filter((item) => item.status !== "pending");

  upcomingList.innerHTML = "";
  historyList.innerHTML = "";

  if (upcoming.length === 0) {
    upcomingList.innerHTML = "<li>No tienes citas próximas.</li>";
  }

  if (history.length === 0) {
    historyList.innerHTML = "<li>Todavía no tienes citas pasadas.</li>";
  }

  upcoming.forEach((item) => {
    upcomingList.innerHTML += `
      <li class="account-item">
        <div class="account-item-info">
          <strong>${item.date} ${item.time}</strong>
          <small>${escapeHtml(item.doctorName)} · ${escapeHtml(item.reason)}</small>
        </div>
        <span class="account-status status-${item.status}">${STATUS_NAMES[item.status]}</span>
        <button type="button" class="account-button-secondary" data-action="receipt" data-id="${item.id}">Comprobante</button>
        <button type="button" class="account-button-danger" data-action="cancel" data-id="${item.id}">Cancelar</button>
      </li>`;
  });

  history.forEach((item) => {
    historyList.innerHTML += `
      <li class="account-item">
        <div class="account-item-info">
          <strong>${item.date} ${item.time}</strong>
          <small>${escapeHtml(item.doctorName)} · ${escapeHtml(item.reason)}</small>
        </div>
        <span class="account-status status-${item.status}">${STATUS_NAMES[item.status]}</span>
        <button type="button" class="account-button-secondary" data-action="receipt" data-id="${item.id}">Comprobante</button>
      </li>`;
  });
}

async function renderFiles() {
  let files;
  try {
    files = await Api.files.list(myPatient.id);
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  filesList.innerHTML = "";

  if (files.length === 0) {
    filesList.innerHTML = "<li>Todavía no tienes archivos.</li>";
    return;
  }

  files.forEach((file) => {
    filesList.innerHTML += `
      <li class="account-item">
        <div class="account-item-info"><strong>${escapeHtml(file.name)}</strong></div>
        <a class="account-button-link" href="${Api.files.downloadUrl(file.id)}" download>Descargar</a>
      </li>`;
  });
}

async function loadAppointments() {
  try {
    myAppointments = await Api.appointments.list({ patientId: myPatient.id });
  } catch (error) {
    showMessage(error.message, true);
    return;
  }
  renderAppointments();
}

async function cancelAppointment(id) {
  const appointment = myAppointments.find((item) => item.id === id);

  if (!appointment || appointment.status !== "pending") {
    return;
  }

  if (!confirm(`¿Cancelar tu cita del ${appointment.date} a las ${appointment.time}?`)) {
    return;
  }

  try {
    await Api.appointments.cancel(id);
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  showMessage("Tu cita fue cancelada.", false);
  loadAppointments();
}

editButton.addEventListener("click", () => {
  setFormEditable(true);
  form.first_name.focus();
});

document.getElementById("cancel-button").addEventListener("click", () => {
  fillForm();
  setFormEditable(false);
});

form.phone.addEventListener("input", () => {
  form.phone.value = form.phone.value.replace(/\D/g, "");
});

form.addEventListener("submit", async (event) => {
  event.preventDefault();

  const patient = {
    firstName: form.first_name.value.trim(),
    lastName: form.last_name.value.trim(),
    phone: form.phone.value.trim(),
    birthDate: form.birth_date.value,
    email: form.email.value.trim().toLowerCase(),
  };

  const error = validatePatient(patient);
  if (error !== "") {
    showMessage(error, true);
    return;
  }

  try {
    myPatient = await Api.patients.update(myPatient.id, patient);
  } catch (requestError) {
    showMessage(requestError.message, true);
    return;
  }

  fillForm();
  setFormEditable(false);
  showMessage("Tus datos se guardaron.", false);
});

upcomingList.addEventListener("click", (event) => {
  const action = event.target.dataset.action;
  const id = Number(event.target.dataset.id);

  if (action === "cancel") {
    cancelAppointment(id);
  }

  if (action === "receipt") {
    location.href = `comprobante.html?id=${id}`;
  }
});

historyList.addEventListener("click", (event) => {
  if (event.target.dataset.action === "receipt") {
    location.href = `comprobante.html?id=${event.target.dataset.id}`;
  }
});

if (location.search.includes("aviso=permiso")) {
  showMessage("No tienes permiso para abrir esa página.", true);
}

async function start() {
  const session = await requireSession(["patient"]);

  try {
    myPatient = await Api.patients.get(session.user.patientId);
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  fillForm();
  setFormEditable(false);
  loadAppointments();
  renderFiles();
}

start();
