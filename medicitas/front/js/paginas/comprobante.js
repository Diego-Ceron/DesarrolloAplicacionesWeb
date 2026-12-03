const message = document.getElementById("receipt-message");
const sheet = document.getElementById("receipt-sheet");
const printButton = document.getElementById("print-button");

function showError(text) {
  message.textContent = text;
  message.hidden = false;
  sheet.hidden = true;
  printButton.disabled = true;
}

function formatDate(date, time) {
  const fullDate = new Date(`${date}T00:00:00`).toLocaleDateString("es-MX", {
    weekday: "long",
    day: "numeric",
    month: "long",
    year: "numeric",
  });

  return `${fullDate} · ${time} h`;
}

async function showReceipt() {
  await requireSession();

  const params = new URLSearchParams(location.search);
  const id = Number(params.get("id"));

  if (!id) {
    showError("No se encontró la cita. Revisa que el enlace sea correcto.");
    return;
  }

  let receipt;
  try {
    receipt = await Api.receipt(id);
  } catch (error) {
    showError(error.message);
    return;
  }

  document.getElementById("folio").textContent = receipt.folio;
  document.getElementById("appointment-date").textContent = formatDate(receipt.date, receipt.time);
  document.getElementById("patient-name").textContent = receipt.patientName;
  document.getElementById("patient-phone").textContent = receipt.patientPhone;
  document.getElementById("doctor-name").textContent = receipt.doctorName;
  document.getElementById("specialty-name").textContent = receipt.specialtyName || "Sin especialidad";
  document.getElementById("reason").textContent = receipt.reason;
  document.getElementById("cancelled-stamp").hidden = receipt.status !== "cancelled";
  sheet.hidden = false;
}

printButton.addEventListener("click", () => {
  window.print();
});

document.getElementById("back-button").addEventListener("click", () => {
  history.back();
});

showReceipt();
