const STATUS_NAMES = {
  pending: "Pendiente",
  arrived: "Asistió",
  attended: "Atendida",
  missed: "No asistió",
  cancelled: "Cancelada",
};

const form = document.getElementById("patient-form");
const formTitle = document.getElementById("form-title");
const message = document.getElementById("patients-message");
const searchInput = document.getElementById("search-input");
const tableBody = document.getElementById("patients-table-body");

let patients = [];
let selectedId = null;
let canEdit = false;

function getFullName(patient) {
  return `${patient.firstName} ${patient.lastName}`;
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

function calculateAge(birthDate) {
  const milliseconds = Date.now() - new Date(`${birthDate}T00:00:00`);
  const years = milliseconds / (365.25 * 24 * 60 * 60 * 1000);
  return Math.floor(years);
}

async function loadPatients() {
  try {
    patients = await Api.patients.list();
  } catch (error) {
    showMessage(error.message, true);
    return;
  }
  renderPatients();
}

function renderPatients() {
  const search = searchInput.value.trim().toLowerCase();

  const visible = patients.filter((patient) => {
    const text = `${getFullName(patient)} ${patient.phone} ${patient.email}`.toLowerCase();
    return text.includes(search);
  });

  tableBody.innerHTML = "";

  if (visible.length === 0) {
    tableBody.innerHTML = `<tr><td colspan="6">No se encontraron pacientes.</td></tr>`;
    return;
  }

  for (const patient of visible) {
    let buttons = "";

    if (canEdit) {
      buttons += `<button type="button" data-action="view" data-id="${patient.id}">Editar</button>`;
    } else {
      buttons += `<button type="button" data-action="view" data-id="${patient.id}">Ver archivos</button>`;
    }

    buttons += `<button type="button" class="patients-button-secondary" data-action="print" data-id="${patient.id}">Ficha</button>`;

    if (canEdit) {
      buttons += `<button type="button" class="patients-button-danger" data-action="delete" data-id="${patient.id}">Eliminar</button>`;
    }

    let rowClass = "";
    if (patient.id === selectedId) {
      rowClass = "is-selected";
    }

    tableBody.innerHTML += `
      <tr class="${rowClass}">
        <td data-label="Paciente">${escapeHtml(getFullName(patient))}</td>
        <td data-label="Edad">${patient.age}</td>
        <td data-label="Teléfono">${escapeHtml(patient.phone)}</td>
        <td data-label="Correo">${escapeHtml(patient.email)}</td>
        <td data-label="Archivos">${patient.filesCount}</td>
        <td>${buttons}</td>
      </tr>`;
  }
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

form.addEventListener("submit", async (event) => {
  event.preventDefault();

  const id = Number(form.patient_id.value);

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

  let saved;
  try {
    if (id) {
      saved = await Api.patients.update(id, patient);
      showMessage("Paciente actualizado.", false);
    } else {
      saved = await Api.patients.create(patient);
      showMessage("Paciente registrado. Ya puedes subir sus archivos.", false);
    }
  } catch (requestError) {
    showMessage(requestError.message, true);
    return;
  }

  await loadPatients();
  selectPatient(saved.id);
});

form.addEventListener("reset", () => {
  form.patient_id.value = "";
  formTitle.textContent = "Nuevo paciente";
  selectedId = null;
  closeFiles();
  renderPatients();
});

form.phone.addEventListener("input", () => {
  form.phone.value = form.phone.value.replace(/\D/g, "");
});

function selectPatient(id) {
  const patient = patients.find((item) => item.id === id);
  if (!patient) {
    return;
  }

  selectedId = id;

  if (canEdit) {
    form.patient_id.value = patient.id;
    form.first_name.value = patient.firstName;
    form.last_name.value = patient.lastName;
    form.phone.value = patient.phone;
    form.birth_date.value = patient.birthDate;
    form.email.value = patient.email;
    formTitle.textContent = "Editar paciente";
  }

  openFiles(patient, canEdit);
  renderPatients();
}

async function deletePatient(id) {
  const patient = patients.find((item) => item.id === id);

  if (!confirm(`¿Eliminar a ${getFullName(patient)} y todos sus archivos?`)) {
    return;
  }

  try {
    await Api.patients.remove(id);
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  form.reset();
  showMessage("Paciente eliminado.", false);
  loadPatients();
}

// ficha para imprimir (el @media print oculta lo demás)
async function printPatientSheet(id) {
  const patient = patients.find((item) => item.id === id);

  let appointments;
  let files;
  try {
    [appointments, files] = await Promise.all([
      Api.appointments.list({ patientId: id }),
      Api.files.list(id),
    ]);
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  let appointmentRows = "";
  appointments.forEach((item) => {
    appointmentRows += `<tr><td>${item.date} ${item.time}</td><td>${escapeHtml(item.doctorName)}</td><td>${escapeHtml(item.reason)}</td><td>${STATUS_NAMES[item.status]}</td></tr>`;
  });

  if (appointmentRows === "") {
    appointmentRows = "<tr><td colspan='4'>Sin citas</td></tr>";
  }

  let fileItems = "";
  files.forEach((file) => {
    fileItems += `<li>${escapeHtml(file.name)}</li>`;
  });

  if (fileItems === "") {
    fileItems = "<li>Sin archivos</li>";
  }

  document.getElementById("patient-sheet").innerHTML = `
    <h1>Ficha del paciente</h1>
    <p><strong>Nombre:</strong> ${escapeHtml(getFullName(patient))}</p>
    <p><strong>Edad:</strong> ${patient.age} años</p>
    <p><strong>Teléfono:</strong> ${escapeHtml(patient.phone)}</p>
    <p><strong>Correo:</strong> ${escapeHtml(patient.email)}</p>

    <h2>Citas</h2>
    <table>
      <tr><th>Fecha</th><th>Doctor</th><th>Motivo</th><th>Estado</th></tr>
      ${appointmentRows}
    </table>

    <h2>Archivos</h2>
    <ul>${fileItems}</ul>`;

  window.print();
}

// un solo listener para los botones de todas las filas
tableBody.addEventListener("click", (event) => {
  const action = event.target.dataset.action;
  const id = Number(event.target.dataset.id);

  if (action === "view") {
    selectPatient(id);
  } else if (action === "print") {
    printPatientSheet(id);
  } else if (action === "delete") {
    deletePatient(id);
  }
});

searchInput.addEventListener("input", () => {
  localStorage.setItem("medicitas-patients-search", searchInput.value);
  renderPatients();
});

async function start() {
  const session = await requireSession(["admin", "reception", "doctor"]);
  canEdit = session.user.role === "admin" || session.user.role === "reception";

  if (!canEdit) {
    document.getElementById("form-section").hidden = true;
  }

  searchInput.value = localStorage.getItem("medicitas-patients-search") || "";
  await loadPatients();

  const linkedId = Number(new URLSearchParams(location.search).get("id"));
  if (linkedId) {
    selectPatient(linkedId);
  }
}

start();
