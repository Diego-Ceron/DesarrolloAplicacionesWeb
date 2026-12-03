const STATUS_NAMES = {
  pending: "Pendiente",
  arrived: "Asistió",
  attended: "Atendida",
  missed: "No asistió",
  cancelled: "Cancelada",
};

// escapa el texto antes de meterlo con innerHTML (evita XSS)
function escapeHtml(text) {
  const element = document.createElement("div");
  element.textContent = text;
  return element.innerHTML;
}

function todayText() {
  const now = new Date();
  const month = String(now.getMonth() + 1).padStart(2, "0");
  const day = String(now.getDate()).padStart(2, "0");
  return `${now.getFullYear()}-${month}-${day}`;
}

function showSummary(summary) {
  document.getElementById("total-today").textContent = summary.appointmentsToday;
  document.getElementById("total-pending").textContent = summary.pendingAppointments;
  document.getElementById("total-patients").textContent = summary.patients;
  document.getElementById("total-doctors").textContent = summary.doctors;
  document.getElementById("total-users").textContent = summary.activeUsers;

  const list = document.getElementById("warnings-list");
  list.innerHTML = "";

  if (summary.warnings.length === 0) {
    list.innerHTML = "<li>No hay avisos.</li>";
    return;
  }

  summary.warnings.forEach((warning) => {
    list.innerHTML += `<li>${escapeHtml(warning)}</li>`;
  });
}

function showAppointments(appointments) {
  const body = document.getElementById("appointments-body");
  const upcoming = appointments.slice(0, 10);

  if (upcoming.length === 0) {
    body.innerHTML = `<tr><td colspan="5">No hay citas pendientes.</td></tr>`;
    return;
  }

  body.innerHTML = "";
  upcoming.forEach((item) => {
    body.innerHTML += `
      <tr>
        <td>${escapeHtml(item.patientName)}</td>
        <td>${escapeHtml(item.doctorName)}</td>
        <td>${item.date}</td>
        <td>${item.time}</td>
        <td>${STATUS_NAMES[item.status]}</td>
      </tr>`;
  });
}

async function start() {
  const session = await requireSession(["admin"]);

  if (session.lastAccess) {
    const lastAccess = document.getElementById("last-access");
    lastAccess.textContent = "Tu último acceso fue el " + formatDateTime(session.lastAccess) + ".";
    lastAccess.hidden = false;
  }

  try {
    const [summary, appointments] = await Promise.all([
      Api.summary(),
      Api.appointments.list({ from: todayText(), status: "pending" }),
    ]);
    showSummary(summary);
    showAppointments(appointments);
  } catch (error) {
    const message = document.getElementById("admin-message");
    message.textContent = error.message;
    message.hidden = false;
  }
}

start();
