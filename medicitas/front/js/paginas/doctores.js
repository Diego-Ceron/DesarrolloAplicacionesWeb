const form = document.getElementById("doctor-form");
const formTitle = document.getElementById("form-title");
const message = document.getElementById("doctors-message");
const searchInput = document.getElementById("search-input");
const specialtyFilter = document.getElementById("specialty-filter");
const tableBody = document.getElementById("doctors-table-body");

let doctors = [];
let specialties = [];

async function loadDoctors() {
  try {
    doctors = await Api.doctors.list();
  } catch (error) {
    showMessage(error.message, true);
    return;
  }
  renderDoctors();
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

function fillSpecialtySelects() {
  form.specialty.innerHTML = `<option value="">Selecciona una especialidad</option>`;
  specialtyFilter.innerHTML = `<option value="">Todas</option>`;

  specialties.forEach((specialty) => {
    const option = `<option value="${specialty.id}">${escapeHtml(specialty.name)}</option>`;
    form.specialty.innerHTML += option;
    specialtyFilter.innerHTML += option;
  });
}

function renderDoctors() {
  const search = searchInput.value.trim().toLowerCase();
  const specialtyId = Number(specialtyFilter.value);

  const visible = doctors.filter((doctor) => {
    const matchesText = `${doctor.name} ${doctor.license}`.toLowerCase().includes(search);
    const matchesSpecialty = !specialtyId || doctor.specialtyId === specialtyId;
    return matchesText && matchesSpecialty;
  });

  tableBody.innerHTML = "";

  if (visible.length === 0) {
    tableBody.innerHTML = `<tr><td colspan="6">No se encontraron doctores.</td></tr>`;
    return;
  }

  for (const doctor of visible) {
    const specialtyName = doctor.specialtyName || "Sin especialidad";

    tableBody.innerHTML += `
      <tr>
        <td data-label="Doctor">${escapeHtml(doctor.name)}</td>
        <td data-label="Cédula">${escapeHtml(doctor.license)}</td>
        <td data-label="Especialidad"><span class="doctors-badge color-${doctor.specialtyId % 5}">${escapeHtml(specialtyName)}</span></td>
        <td data-label="Teléfono">${escapeHtml(doctor.phone)}</td>
        <td data-label="Citas pendientes">${doctor.pendingCount}</td>
        <td>
          <button type="button" data-action="edit" data-id="${doctor.id}">Editar</button>
          <button type="button" class="doctors-button-danger" data-action="delete" data-id="${doctor.id}">Eliminar</button>
        </td>
      </tr>`;
  }
}

function validateDoctor(doctor) {
  const namePattern = /^[A-Za-zÁÉÍÓÚÑáéíóúñ. ]{3,}$/;
  const licensePattern = /^\d{7,8}$/;
  const phonePattern = /^\d{10}$/;

  if (!namePattern.test(doctor.name)) {
    return "Escribe un nombre válido (solo letras).";
  }

  if (!licensePattern.test(doctor.license)) {
    return "La cédula debe tener 7 u 8 dígitos.";
  }

  const licenseExists = doctors.some((item) => item.license === doctor.license && item.id !== doctor.id);
  if (licenseExists) {
    return "Ya existe un doctor con esa cédula.";
  }

  if (!doctor.specialtyId) {
    return "Selecciona una especialidad.";
  }

  if (!phonePattern.test(doctor.phone)) {
    return "El teléfono debe tener 10 dígitos.";
  }

  return "";
}

form.addEventListener("submit", async (event) => {
  event.preventDefault();

  const isNew = form.doctor_id.value === "";

  const doctor = {
    id: Number(form.doctor_id.value) || 0,
    name: form.doctor_name.value.trim(),
    license: form.license.value.trim(),
    specialtyId: Number(form.specialty.value),
    phone: form.phone.value.trim(),
  };

  const error = validateDoctor(doctor);
  if (error !== "") {
    showMessage(error, true);
    return;
  }

  try {
    if (isNew) {
      await Api.doctors.create(doctor);
      showMessage("Doctor registrado.", false);
    } else {
      await Api.doctors.update(doctor.id, doctor);
      showMessage("Doctor actualizado.", false);
    }
  } catch (requestError) {
    showMessage(requestError.message, true);
    return;
  }

  form.reset();
  loadDoctors();
});

form.addEventListener("reset", () => {
  form.doctor_id.value = "";
  formTitle.textContent = "Nuevo doctor";
});

form.license.addEventListener("input", () => {
  form.license.value = form.license.value.replace(/\D/g, "");
});

form.phone.addEventListener("input", () => {
  form.phone.value = form.phone.value.replace(/\D/g, "");
});

function editDoctor(id) {
  const doctor = doctors.find((item) => item.id === id);

  form.doctor_id.value = doctor.id;
  form.doctor_name.value = doctor.name;
  form.license.value = doctor.license;
  form.specialty.value = doctor.specialtyId;
  form.phone.value = doctor.phone;
  formTitle.textContent = "Editar doctor";
  form.doctor_name.focus();
}

async function deleteDoctor(id) {
  const doctor = doctors.find((item) => item.id === id);

  if (doctor.pendingCount > 0) {
    showMessage(`No se puede eliminar a ${doctor.name}: tiene ${doctor.pendingCount} cita(s) pendiente(s).`, true);
    return;
  }

  if (!confirm(`¿Eliminar al doctor ${doctor.name}?`)) {
    return;
  }

  try {
    await Api.doctors.remove(id);
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  form.reset();
  showMessage("Doctor eliminado.", false);
  loadDoctors();
}

tableBody.addEventListener("click", (event) => {
  const action = event.target.dataset.action;
  const id = Number(event.target.dataset.id);

  if (action === "edit") {
    editDoctor(id);
  } else if (action === "delete") {
    deleteDoctor(id);
  }
});

searchInput.addEventListener("input", renderDoctors);
specialtyFilter.addEventListener("change", renderDoctors);

document.getElementById("print-button").addEventListener("click", () => {
  window.print();
});

async function start() {
  await requireSession(["admin"]);

  try {
    specialties = await Api.specialties.list();
  } catch (error) {
    showMessage(error.message, true);
  }

  fillSpecialtySelects();
  loadDoctors();
}

start();
