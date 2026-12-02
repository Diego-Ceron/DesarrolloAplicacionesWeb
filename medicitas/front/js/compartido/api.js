// api.js: funciones para hablar con el backend (PHP) usando fetch().
// Todas las pantallas lo cargan antes de su propio JS:
//   <script src="../js/compartido/api.js" defer></script>
//
// Cada función devuelve una promesa. Ejemplo:
//   const patients = await Api.patients.list();
//   Api.patients.create(data).then(...).catch((error) => showMessage(error.message, true));

const API_URL = "../../back/api/";

// Hace la petición y devuelve los datos en JSON.
// Si el servidor responde con error (4xx o 5xx) lanza un Error con el mensaje del servidor.
async function apiRequest(file, options = {}) {
  const { method = "GET", params = null, body = null } = options;

  let url = API_URL + file;
  if (params) {
    url += "?" + new URLSearchParams(params).toString();
  }

  const settings = { method, credentials: "same-origin", headers: {} };

  if (body instanceof FormData) {
    settings.body = body; // archivos: el navegador pone el Content-Type solo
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

  // 204 No Content: todo salió bien, pero no hay datos
  if (response.status === 204) {
    return null;
  }

  const data = await response.json().catch(() => null);

  if (response.ok && data === null) {
    throw new Error(serverError);
  }

  if (!response.ok) {
    // Sesión vencida o sin iniciar: se manda al login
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

// Lee una cookie por su nombre (por ejemplo "medicitas_usuario")
function getCookie(name) {
  const found = document.cookie.split("; ").find((item) => item.startsWith(name + "="));
  return found ? decodeURIComponent(found.split("=")[1]) : "";
}

// Atajos para cada recurso de la API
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
  // Integrante 1
  session: {
    login: (login, password, remember = false) => apiRequest("sesion.php", { method: "POST", body: { login, password, remember } }),
    current: () => apiRequest("sesion.php"),
    logout: () => apiRequest("sesion.php", { method: "DELETE" }),
  },
  register: (data) => apiRequest("registro.php", { method: "POST", body: data }),
  summary: () => apiRequest("resumen.php"),

  // Integrante 2
  appointments: {
    ...resource("citas.php"),
    changeStatus: (id, status) => apiRequest("citas.php", { method: "PUT", params: { id }, body: { status } }),
    cancel: (id) => apiRequest("citas.php", { method: "DELETE", params: { id } }),
  },
  slots: (doctorId, date) => apiRequest("horarios.php", { params: { doctorId, date } }),

  // Integrante 3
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

  // Integrante 4
  specialties: resource("especialidades.php"),
  doctors: resource("doctores.php"),
  availability: {
    get: (doctorId) => apiRequest("disponibilidad.php", { params: { doctorId } }),
    save: (doctorId, schedule) => apiRequest("disponibilidad.php", { method: "PUT", params: { doctorId }, body: { schedule } }),
  },
  receipt: (id) => apiRequest("comprobante.php", { params: { id } }),
};

// ---------------------------------------------------------------------
// Funciones de apoyo que usan todas las páginas
// ---------------------------------------------------------------------

const API_ROLE_NAMES = {
  admin: "Administrador",
  reception: "Recepción",
  doctor: "Doctor",
  patient: "Paciente",
};

// Revisa que haya sesión y que el rol pueda abrir la página.
// Si no hay sesión manda al login; si el rol no puede, lo manda a su panel.
// Devuelve { user, panel, lastAccess }.
async function requireSession(roles = null) {
  const data = await Api.session.current();

  if (!data.user) {
    location.href = "login.html";
    return new Promise(() => {}); // la página no sigue cargando
  }

  if (roles && !roles.includes(data.user.role)) {
    location.href = data.panel + "?aviso=permiso";
    return new Promise(() => {});
  }

  setupHeader(data);
  return data;
}

// Botón "Cerrar sesión", nombre del rol y enlace al panel en el encabezado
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

// "27/11/2026 20:45" a partir de "2026-11-27 20:45:00"
function formatDateTime(text) {
  if (!text) {
    return "";
  }
  const date = new Date(text.replace(" ", "T"));
  return date.toLocaleString("es-MX", { dateStyle: "medium", timeStyle: "short" });
}
