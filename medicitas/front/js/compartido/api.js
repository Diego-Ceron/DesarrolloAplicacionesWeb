// de front/paginas a back/api
const API_URL = "../../back/api/";

async function apiRequest(file, options = {}) {
  const { method = "GET", params = null, body = null } = options;

  let url = API_URL + file;
  if (params) {
    url += "?" + new URLSearchParams(params).toString();
  }

  const settings = { method, credentials: "same-origin", headers: {} };

  if (body instanceof FormData) {
    settings.body = body;
  } else if (body !== null) {
    settings.headers["Content-Type"] = "application/json";
    settings.body = JSON.stringify(body);
  }

  const serverError = "No se pudo conectar con el servidor. Abre la página desde http://localhost/medicitas/front/paginas/login.html con Apache y MySQL encendidos.";

  let response;
  try {
    response = await fetch(url, settings);
  } catch {
    throw new Error(serverError);
  }

  if (response.status === 204) {
    return null;
  }

  const data = await response.json().catch(() => null);

  if (response.ok && data === null) {
    throw new Error(serverError);
  }

  if (!response.ok) {
    if (response.status === 401 && !location.pathname.endsWith("login.html")) {
      location.href = "login.html";
    }

    const error = new Error(data && data.error ? data.error : "Error " + response.status);
    error.status = response.status;
    error.fields = data && data.fields ? data.fields : {};
    throw error;
  }

  return data;
}

function getCookie(name) {
  const found = document.cookie.split("; ").find((item) => item.startsWith(name + "="));
  return found ? decodeURIComponent(found.split("=")[1]) : "";
}

// list/get/create/update/remove de un recurso
function resource(file) {
  return {
    list: (params) => apiRequest(file, { params }),
    get: (id) => apiRequest(file, { params: { id } }),
    create: (data) => apiRequest(file, { method: "POST", body: data }),
    update: (id, data) => apiRequest(file, { method: "PUT", params: { id }, body: data }),
    remove: (id) => apiRequest(file, { method: "DELETE", params: { id } }),
  };
}

const Api = {
  session: {
    login: (login, password, remember = false) => apiRequest("sesion.php", { method: "POST", body: { login, password, remember } }),
    current: () => apiRequest("sesion.php"),
    logout: () => apiRequest("sesion.php", { method: "DELETE" }),
  },
  register: (data) => apiRequest("registro.php", { method: "POST", body: data }),
  summary: () => apiRequest("resumen.php"),

  appointments: {
    ...resource("citas.php"),
    changeStatus: (id, status) => apiRequest("citas.php", { method: "PUT", params: { id }, body: { status } }),
    cancel: (id) => apiRequest("citas.php", { method: "DELETE", params: { id } }),
  },
  slots: (doctorId, date) => apiRequest("horarios.php", { params: { doctorId, date } }),

  patients: resource("pacientes.php"),
  files: {
    list: (patientId) => apiRequest("archivos.php", { params: { patientId } }),
    upload: (patientId, file) => {
      const form = new FormData();
      form.append("patientId", patientId);
      form.append("archivo", file);
      return apiRequest("archivos.php", { method: "POST", body: form });
    },
    downloadUrl: (id) => API_URL + "archivos.php?download=" + id,
    remove: (id) => apiRequest("archivos.php", { method: "DELETE", params: { id } }),
  },
  users: {
    ...resource("usuarios.php"),
    setActive: (id, active) => apiRequest("usuarios.php", { method: "PUT", params: { id }, body: { active } }),
    resetPassword: (id) => apiRequest("usuarios.php", { method: "POST", params: { id, action: "reset-password" } }),
  },

  specialties: resource("especialidades.php"),
  doctors: resource("doctores.php"),
  availability: {
    get: (doctorId) => apiRequest("disponibilidad.php", { params: { doctorId } }),
    save: (doctorId, schedule) => apiRequest("disponibilidad.php", { method: "PUT", params: { doctorId }, body: { schedule } }),
  },
  receipt: (id) => apiRequest("comprobante.php", { params: { id } }),
};

const API_ROLE_NAMES = {
  admin: "Administrador",
  reception: "Recepción",
  doctor: "Doctor",
  patient: "Paciente",
};

async function requireSession(roles = null) {
  const data = await Api.session.current();

  if (!data.user) {
    location.href = "login.html";
    return new Promise(() => {});
  }

  if (roles && !roles.includes(data.user.role)) {
    location.href = data.panel + "?aviso=permiso";
    return new Promise(() => {});
  }

  setupHeader(data);
  return data;
}

function setupHeader(data) {
  const logoutButton = document.getElementById("logout-button");
  if (logoutButton) {
    logoutButton.addEventListener("click", async () => {
      try {
        await Api.session.logout();
      } finally {
        location.href = "login.html";
      }
    });
  }

  const roleText = document.getElementById("user-role");
  if (roleText) {
    const roleName = API_ROLE_NAMES[data.user.role];
    roleText.textContent = data.user.name === roleName ? roleName : data.user.name + " · " + roleName;
  }

  document.querySelectorAll("[data-panel-link]").forEach((link) => {
    link.href = data.panel;
  });
}

function formatDateTime(text) {
  if (!text) {
    return "";
  }
  const date = new Date(text.replace(" ", "T"));
  return date.toLocaleString("es-MX", { dateStyle: "medium", timeStyle: "short" });
}
