// traduce los campos de la API a los que usan citas, recepción y doctor

// lo que usan las páginas; ready se resuelve cuando ya cargó todo
window.MedicitasBridge = (() => {
  // la API usa nombres en inglés y las páginas en español
  const ROLE_TO_PAGE = { admin: "admin", reception: "recepcion", doctor: "doctor", patient: "paciente" };
  const STATUS_TO_PAGE = { pending: "pendiente", arrived: "asistio", attended: "atendida", missed: "no-asistio", cancelled: "cancelada" };
  const STATUS_TO_API = { pendiente: "pending", asistio: "arrived", atendida: "attended", "no-asistio": "missed", cancelada: "cancelled" };

  const PERMISSIONS = {
    "citas.ver": ["admin", "reception", "doctor", "patient"],
    "citas.crear": ["admin", "reception", "patient"],
    "citas.editar": ["admin", "reception", "patient"],
    "citas.cancelar": ["admin", "reception", "patient"],
    "citas.estado": ["admin", "reception", "doctor"],
  };

  let session = null;
  let patients = [];
  let doctors = [];
  let appointments = [];
  const availability = {};

  function toPagePatient(p) {
    return { id: p.id, nombre: `${p.firstName} ${p.lastName}`, firstName: p.firstName, lastName: p.lastName, telefono: p.phone };
  }

  function toPageDoctor(d) {
    return { id: d.id, nombre: d.name, especialidad: d.specialtyName };
  }

  function toPageAppointment(a) {
    return {
      id: a.id,
      pacienteId: a.patientId,
      doctorId: a.doctorId,
      fecha: a.date,
      hora: a.time,
      motivo: a.reason,
      estado: STATUS_TO_PAGE[a.status],
    };
  }

  function replaceAppointment(apiAppointment) {
    const updated = toPageAppointment(apiAppointment);
    const index = appointments.findIndex((a) => a.id === updated.id);

    if (index === -1) {
      appointments.push(updated);
    } else {
      appointments[index] = updated;
    }

    return updated;
  }

  // revisa la sesión y trae todo al mismo tiempo con Promise.all
  async function load() {
    const data = await Api.session.current();

    if (!data.user) {
      location.href = "login.html";
      return new Promise(() => {});
    }

    session = data.user;
    setupHeader(data);

    const [patientList, doctorList, appointmentList] = await Promise.all([
      Api.patients.list(),
      Api.doctors.list(),
      Api.appointments.list(),
    ]);

    patients = patientList.map(toPagePatient);
    doctors = doctorList.map(toPageDoctor);
    appointments = appointmentList.map(toPageAppointment);

    const schedules = await Promise.all(doctorList.map((d) => Api.availability.get(d.id)));
    schedules.forEach((item) => {
      availability[item.doctorId] = item.schedule;
    });
  }

  const ready = load().catch((error) => {
    notify(error.message);
    throw error;
  });

  function getSession() {
    if (!session) {
      return null;
    }
    return {
      usuario: session.username,
      nombre: session.name,
      rol: ROLE_TO_PAGE[session.role],
      doctorId: session.doctorId,
      pacienteId: session.patientId,
    };
  }

  function getRole() {
    return session ? ROLE_TO_PAGE[session.role] : null;
  }

  function can(permission) {
    return session !== null && (PERMISSIONS[permission] || []).includes(session.role);
  }

  // devuelve una fecha en formato AAAA-MM-DD usando la hora local (no UTC)
  function dateLocal(date) {
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");
    return `${date.getFullYear()}-${month}-${day}`;
  }

  const getPatients = () => patients;
  const getDoctors = () => doctors;
  const getAppointments = () => appointments;

  function getDoctorAvailability(doctorId, date) {
    const schedule = availability[doctorId];
    if (!schedule) {
      return [];
    }

    const weekday = (new Date(`${date}T00:00:00`).getDay() + 6) % 7;
    const day = schedule[weekday];

    return day && day.works ? [{ inicio: day.start, fin: day.end }] : [];
  }

  async function saveAppointment(cita) {
    const created = await Api.appointments.create({
      patientId: Number(cita.pacienteId),
      doctorId: Number(cita.doctorId),
      date: cita.fecha,
      time: cita.hora,
      reason: cita.motivo,
    });
    return replaceAppointment(created);
  }

  // si solo cambia el estado usa changeStatus, si no reprograma
  async function updateAppointment(id, changes) {
    const keys = Object.keys(changes);
    let updated;

    if (keys.length === 1 && keys[0] === "estado") {
      updated = await Api.appointments.changeStatus(id, STATUS_TO_API[changes.estado]);
    } else {
      updated = await Api.appointments.update(id, {
        patientId: Number(changes.pacienteId),
        doctorId: Number(changes.doctorId),
        date: changes.fecha,
        time: changes.hora,
        reason: changes.motivo,
      });
    }

    return replaceAppointment(updated);
  }

  function notify(message) {
    let box = document.getElementById("bridge-aviso");

    if (!box) {
      box = document.createElement("div");
      box.id = "bridge-aviso";
      box.setAttribute("role", "status");
      box.style.cssText = "position:fixed;right:1rem;bottom:1rem;max-width:22rem;padding:0.8rem 1rem;" +
        "border-radius:0.5rem;background:#23343d;color:#fff;box-shadow:0 0.5rem 1rem rgb(0 0 0 / 25%);z-index:1000";
      document.body.appendChild(box);
    }

    box.textContent = message;
    box.hidden = false;
    clearTimeout(box.timer);
    box.timer = setTimeout(() => {
      box.hidden = true;
    }, 4000);
  }

  return {
    ready, getSession, getRole, can, dateLocal, getPatients, getDoctors, getAppointments,
    getDoctorAvailability, saveAppointment, updateAppointment, notify,
  };
})();
