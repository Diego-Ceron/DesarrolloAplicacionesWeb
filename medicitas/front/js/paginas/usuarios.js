const ROLE_NAMES = {
  admin: "Administrador",
  reception: "Recepción",
  doctor: "Doctor",
  patient: "Paciente",
};

let users = [];
let doctors = [];
let session = null;

const form = document.getElementById("user-form");
const formTitle = document.getElementById("form-title");
const saveButton = document.getElementById("save-button");
const doctorField = document.getElementById("doctor-field");
const message = document.getElementById("users-message");
const searchInput = document.getElementById("search-input");
const roleFilter = document.getElementById("role-filter");
const tableBody = document.getElementById("users-table-body");

async function loadUsers() {
  try {
    users = await Api.users.list();
  } catch (error) {
    showMessage(error.message, true);
    return;
  }
  fillDoctorSelect(form.doctor.value);
  renderUsers();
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

function isValidPassword(password) {
  return password.length >= 8 && /[A-Za-z]/.test(password) && /\d/.test(password);
}

function isLastActiveAdmin(user) {
  const activeAdmins = users.filter((item) => item.role === "admin" && item.active);
  return user.role === "admin" && user.active && activeAdmins.length === 1;
}

function fillDoctorSelect(selectedDoctorId) {
  const editingId = Number(form.user_id.value);
  const usedDoctors = users
    .filter((item) => item.role === "doctor" && item.id !== editingId)
    .map((item) => item.doctorId);

  form.doctor.innerHTML = `<option value="">Selecciona un doctor</option>`;

  doctors.forEach((doctor) => {
    if (!usedDoctors.includes(doctor.id)) {
      form.doctor.innerHTML += `<option value="${doctor.id}">${escapeHtml(doctor.name)}</option>`;
    }
  });

  form.doctor.value = selectedDoctorId || "";
}

function toggleDoctorField() {
  doctorField.hidden = form.role.value !== "doctor";
}

function renderUsers() {
  const search = searchInput.value.trim().toLowerCase();
  const role = roleFilter.value;

  const visible = users.filter((user) => {
    const matchesText = `${user.name} ${user.username}`.toLowerCase().includes(search);
    const matchesRole = role === "" || user.role === role;
    return matchesText && matchesRole;
  });

  tableBody.innerHTML = "";

  if (visible.length === 0) {
    tableBody.innerHTML = `<tr><td colspan="5">No se encontraron cuentas.</td></tr>`;
    return;
  }

  for (const user of visible) {
    let name = escapeHtml(user.name);
    if (user.id === session.user.id) {
      name += " (tú)";
    }

    let statusText = "Activa";
    let statusButton = `<button type="button" class="users-button-danger" data-action="status" data-id="${user.id}">Desactivar</button>`;
    let rowClass = "";

    if (!user.active) {
      statusText = "Inactiva";
      statusButton = `<button type="button" data-action="status" data-id="${user.id}">Activar</button>`;
      rowClass = "is-inactive";
    }

    let editButton = "";
    if (user.role !== "patient") {
      editButton = `<button type="button" class="users-button-secondary" data-action="edit" data-id="${user.id}">Editar</button>`;
    }

    tableBody.innerHTML += `
      <tr class="${rowClass}">
        <td data-label="Nombre">${name}</td>
        <td data-label="Usuario">${escapeHtml(user.username)}</td>
        <td data-label="Rol"><span class="users-role role-${user.role}">${ROLE_NAMES[user.role]}</span></td>
        <td data-label="Estado">${statusText}</td>
        <td>
          ${editButton}
          <button type="button" class="users-button-secondary" data-action="password" data-id="${user.id}">Restablecer clave</button>
          ${statusButton}
        </td>
      </tr>`;
  }
}

function validateUser(user, isNew) {
  const namePattern = /^[A-Za-zÁÉÍÓÚÑáéíóúñ. ]{2,}$/;
  const usernamePattern = /^[a-z0-9._-]{3,30}$/;

  if (!namePattern.test(user.name)) {
    return "Escribe un nombre válido (solo letras).";
  }

  if (!usernamePattern.test(user.username)) {
    return "El usuario debe tener de 3 a 30 caracteres: letras, números, punto o guion.";
  }

  if (users.some((item) => item.username === user.username && item.id !== user.id)) {
    return "Ese usuario ya existe.";
  }

  if (user.role === "") {
    return "Selecciona un rol.";
  }

  if (user.role === "doctor" && !user.doctorId) {
    return "Selecciona el doctor de esta cuenta.";
  }

  if (isNew && !isValidPassword(user.password)) {
    return "La contraseña debe tener mínimo 8 caracteres, con letras y números.";
  }

  if (!isNew && user.password !== "" && !isValidPassword(user.password)) {
    return "La contraseña debe tener mínimo 8 caracteres, con letras y números.";
  }

  const oldUser = users.find((item) => item.id === user.id);
  if (oldUser && isLastActiveAdmin(oldUser) && user.role !== "admin") {
    return "Debe quedar al menos un administrador activo.";
  }

  return "";
}

form.role.addEventListener("change", toggleDoctorField);

form.addEventListener("submit", async (event) => {
  event.preventDefault();

  const isNew = form.user_id.value === "";

  const user = {
    id: Number(form.user_id.value) || 0,
    name: form.full_name.value.trim(),
    username: form.username.value.trim().toLowerCase(),
    role: form.role.value,
    doctorId: null,
    password: form.password.value,
  };

  if (user.role === "doctor") {
    user.doctorId = Number(form.doctor.value) || null;
  }

  const error = validateUser(user, isNew);
  if (error !== "") {
    showMessage(error, true);
    return;
  }

  try {
    if (isNew) {
      await Api.users.create(user);
      showMessage(`Cuenta "${user.username}" creada.`, false);
    } else {
      await Api.users.update(user.id, user);
      showMessage("Cuenta actualizada.", false);
    }
  } catch (requestError) {
    showMessage(requestError.message, true);
    return;
  }

  form.reset();
  loadUsers();
});

form.addEventListener("reset", () => {
  form.user_id.value = "";
  formTitle.textContent = "Nueva cuenta";
  saveButton.textContent = "Crear cuenta";
  document.getElementById("password-label").textContent = "Contraseña";

  setTimeout(() => {
    fillDoctorSelect(null);
    toggleDoctorField();
    renderUsers();
  });
});

function editUser(id) {
  const user = users.find((item) => item.id === id);

  form.user_id.value = user.id;
  form.full_name.value = user.name;
  form.username.value = user.username;
  form.role.value = user.role;
  form.password.value = "";

  fillDoctorSelect(user.doctorId);
  toggleDoctorField();

  formTitle.textContent = `Editar: ${user.username}`;
  saveButton.textContent = "Guardar cambios";
  document.getElementById("password-label").textContent = "Nueva contraseña (déjala vacía para no cambiarla)";
  form.full_name.focus();
}

async function changeStatus(id) {
  const user = users.find((item) => item.id === id);

  if (user.active) {
    if (user.id === session.user.id) {
      showMessage("No puedes desactivar tu propia cuenta.", true);
      return;
    }

    if (isLastActiveAdmin(user)) {
      showMessage("No se puede desactivar al último administrador.", true);
      return;
    }

    if (!confirm(`¿Desactivar la cuenta "${user.username}"? Ya no podrá iniciar sesión.`)) {
      return;
    }
  }

  try {
    await Api.users.setActive(id, !user.active);
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  if (user.active) {
    showMessage("Cuenta desactivada.", false);
  } else {
    showMessage("Cuenta activada.", false);
  }

  loadUsers();
}

async function resetPassword(id) {
  const user = users.find((item) => item.id === id);

  if (!confirm(`¿Crear una contraseña nueva para "${user.username}"? La anterior dejará de funcionar.`)) {
    return;
  }

  let data;
  try {
    data = await Api.users.resetPassword(id);
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  document.getElementById("password-title").textContent = `Nueva contraseña para ${data.username}`;
  document.getElementById("password-value").textContent = data.temporaryPassword;
  document.getElementById("password-box").hidden = false;
}

document.getElementById("password-close").addEventListener("click", () => {
  document.getElementById("password-box").hidden = true;
});

tableBody.addEventListener("click", (event) => {
  const action = event.target.dataset.action;
  const id = Number(event.target.dataset.id);

  if (action === "edit") {
    editUser(id);
  } else if (action === "status") {
    changeStatus(id);
  } else if (action === "password") {
    resetPassword(id);
  }
});

searchInput.addEventListener("input", renderUsers);
roleFilter.addEventListener("change", renderUsers);

async function start() {
  session = await requireSession(["admin"]);

  try {
    doctors = await Api.doctors.list();
  } catch (error) {
    showMessage(error.message, true);
  }

  fillDoctorSelect(null);
  loadUsers();
}

start();
