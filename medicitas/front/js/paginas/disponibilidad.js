// días de la semana en el mismo orden que la base de datos (0 = lunes)
const DAYS = ["Lunes", "Martes", "Miércoles", "Jueves", "Viernes", "Sábado", "Domingo"];
const FIRST_HOUR = 8;
const LAST_HOUR = 17;

let session = null;
let isDoctor = false;
let currentSchedule = [];

const form = document.getElementById("availability-form");
const doctorSelect = document.getElementById("doctor-select");
const scheduleBody = document.getElementById("schedule-body");
const message = document.getElementById("availability-message");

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

function getHourOptions() {
  let options = "";

  for (let hour = FIRST_HOUR; hour <= LAST_HOUR; hour++) {
    const text = `${String(hour).padStart(2, "0")}:00`;
    options += `<option value="${text}">${text}</option>`;
  }

  return options;
}

async function loadSchedule() {
  try {
    const data = await Api.availability.get(Number(doctorSelect.value));
    currentSchedule = data.schedule;
  } catch (error) {
    showMessage(error.message, true);
    return;
  }
  renderSchedule();
}

function renderSchedule() {
  const schedule = currentSchedule;
  const hourOptions = getHourOptions();

  scheduleBody.innerHTML = "";

  DAYS.forEach((day, index) => {
    scheduleBody.innerHTML += `
      <tr id="day-${index}">
        <td data-label="Día">${day}</td>
        <td><input type="checkbox" name="works-${index}" aria-label="Atiende el ${day}"></td>
        <td><select name="start-${index}" aria-label="Hora de inicio del ${day}">${hourOptions}</select></td>
        <td><select name="end-${index}" aria-label="Hora de fin del ${day}">${hourOptions}</select></td>
      </tr>`;
  });

  schedule.forEach((day, index) => {
    form[`works-${index}`].checked = day.works;
    form[`start-${index}`].value = day.start;
    form[`end-${index}`].value = day.end;
    updateDayRow(index);
  });
}

function updateDayRow(index) {
  const works = form[`works-${index}`].checked;
  const row = document.getElementById(`day-${index}`);

  form[`start-${index}`].disabled = !works;
  form[`end-${index}`].disabled = !works;
  row.classList.toggle("is-day-off", !works);
}

function readScheduleFromForm() {
  const schedule = [];

  for (let i = 0; i < 7; i++) {
    schedule.push({
      works: form[`works-${i}`].checked,
      start: form[`start-${i}`].value,
      end: form[`end-${i}`].value,
    });
  }

  return schedule;
}

function findInvalidDay(schedule) {
  for (let i = 0; i < 7; i++) {
    const row = document.getElementById(`day-${i}`);
    row.classList.remove("is-invalid");

    if (schedule[i].works && schedule[i].end <= schedule[i].start) {
      row.classList.add("is-invalid");
      return DAYS[i];
    }
  }

  return "";
}

function fillDoctorSelect(doctors) {
  doctors.forEach((doctor) => {
    doctorSelect.innerHTML += `<option value="${doctor.id}">${escapeHtml(doctor.name)}</option>`;
  });

  if (isDoctor) {
    doctorSelect.value = session.user.doctorId;
    doctorSelect.disabled = true;
  }
}

scheduleBody.addEventListener("change", (event) => {
  if (event.target.type === "checkbox") {
    const index = Number(event.target.name.replace("works-", ""));
    updateDayRow(index);
  }
});

doctorSelect.addEventListener("change", () => {
  message.hidden = true;
  loadSchedule();
});

document.getElementById("copy-button").addEventListener("click", () => {
  for (let i = 1; i < 5; i++) {
    form[`works-${i}`].checked = form["works-0"].checked;
    form[`start-${i}`].value = form["start-0"].value;
    form[`end-${i}`].value = form["end-0"].value;
    updateDayRow(i);
  }

  showMessage("Se copió el horario del lunes al resto de la semana (martes a viernes).", false);
});

document.getElementById("discard-button").addEventListener("click", () => {
  renderSchedule();
  showMessage("Se descartaron los cambios.", false);
});

form.addEventListener("submit", async (event) => {
  event.preventDefault();

  const doctorId = Number(doctorSelect.value);
  const schedule = readScheduleFromForm();

  const invalidDay = findInvalidDay(schedule);
  if (invalidDay !== "") {
    showMessage(`Revisa el ${invalidDay}: la hora de fin debe ser mayor que la de inicio.`, true);
    return;
  }

  let data;
  try {
    data = await Api.availability.save(doctorId, schedule);
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  currentSchedule = data.schedule;

  if (data.appointmentsOutside > 0) {
    showMessage(`Horario guardado. Hay ${data.appointmentsOutside} cita(s) pendiente(s) fuera del nuevo horario.`, true);
  } else {
    showMessage("Horario guardado.", false);
  }
});

async function start() {
  session = await requireSession(["admin", "doctor"]);
  isDoctor = session.user.role === "doctor";

  let doctors = [];
  try {
    doctors = await Api.doctors.list();
  } catch (error) {
    showMessage(error.message, true);
    return;
  }

  fillDoctorSelect(doctors);
  loadSchedule();
}

start();
