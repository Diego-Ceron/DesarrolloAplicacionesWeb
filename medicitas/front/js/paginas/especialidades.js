const form = document.getElementById("specialty-form");
const formTitle = document.getElementById("form-title");
const message = document.getElementById("specialties-message");
const searchInput = document.getElementById("search-input");
const tableBody = document.getElementById("specialties-table-body");

let specialties = [];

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

async function loadSpecialties() {
  try {
    specialties = await Api.specialties.list();
  } catch (error) {
    showMessage(error.message, true);
    return;
  }
  renderSpecialties();
}

function renderSpecialties() {
  const search = searchInput.value.trim().toLowerCase();

  const visible = specialties.filter((specialty) => {
    return `${specialty.name} ${specialty.description}`.toLowerCase().includes(search);
  });

  tableBody.innerHTML = "";

  if (visible.length === 0) {
    tableBody.innerHTML = `<tr><td colspan="4">No se encontraron especialidades.</td></tr>`;
    return;
  }

  for (const specialty of visible) {
    tableBody.innerHTML += `
      <tr>
        <td data-label="Especialidad"><span class="specialties-badge color-${specialty.id % 5}">${escapeHtml(specialty.name)}</span></td>
        <td data-label="Descripción">${escapeHtml(specialty.description)}</td>
        <td data-label="Doctores">${specialty.doctorsCount}</td>
        <td>
          <button type="button" data-action="edit" data-id="${specialty.id}">Editar</button>
          <button type="button" class="specialties-button-danger" data-action="delete" data-id="${specialty.id}">Eliminar</button>
        </td>
      </tr>`;
  }
}

function validateSpecialty(specialty) {
  if (specialty.name.length < 3) {
    return "Escribe el nombre de la especialidad (mínimo 3 letras).";
  }

  const nameExists = specialties.some((item) => {
    return item.name.toLowerCase() === specialty.name.toLowerCase() && item.id !== specialty.id;
  });

  if (nameExists) {
    return "Ya existe una especialidad con ese nombre.";
  }

  return "";
}

form.addEventListener("submit", async (event) => {
  event.preventDefault();

  const isNew = form.specialty_id.value === "";

  const specialty = {
    id: Number(form.specialty_id.value) || 0,
    name: form.specialty_name.value.trim(),
    description: form.description.value.trim(),
  };

  const error = validateSpecialty(specialty);
  if (error !== "") {
    showMessage(error, true);
    return;
  }

  try {
    if (isNew) {
      await Api.specialties.create(specialty);
      showMessage("Especialidad registrada.", false);
    } else {
      await Api.specialties.update(specialty.id, specialty);
      showMessage("Especialidad actualizada.", false);
    }
  } catch (requestError) {
    showMessage(requestError.message, true);
    return;
  }

  form.reset();
  loadSpecialties();
});

form.addEventListener("reset", () => {
  form.specialty_id.value = "";
  formTitle.textContent = "Nueva especialidad";
});

function editSpecialty(id) {
  const specialty = specialties.find((item) => item.id === id);

  form.specialty_id.value = specialty.id;
  form.specialty_name.value = specialty.name;
  form.description.value = specialty.description;
  formTitle.textContent = "Editar especialidad";
  form.specialty_name.focus();
}

async function deleteSpecialty(id) {
  const specialty = specialties.find((item) => item.id === id);

  if (specialty.doctorsCount > 0) {
    showMessage(`No se puede eliminar "${specialty.name}": tiene ${specialty.doctorsCount} doctor(es) asignado(s). Cámbialos de especialidad primero.`, true);
    return;
  }

  if (!confirm(`¿Eliminar la especialidad "${specialty.name}"?`)) {
    return;
  }

  try {
    await Api.specialties.remove(id);
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  form.reset();
  showMessage("Especialidad eliminada.", false);
  loadSpecialties();
}

tableBody.addEventListener("click", (event) => {
  const action = event.target.dataset.action;
  const id = Number(event.target.dataset.id);

  if (action === "edit") {
    editSpecialty(id);
  } else if (action === "delete") {
    deleteSpecialty(id);
  }
});

searchInput.addEventListener("input", renderSpecialties);

requireSession(["admin"]).then(loadSpecialties);
