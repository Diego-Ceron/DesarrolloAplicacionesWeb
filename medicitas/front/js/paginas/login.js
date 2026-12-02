const form = document.querySelector(".login-form");
const message = document.getElementById("login-message");
const submitButton = form.querySelector("button[type=submit]");

function showMessage(text, isInfo = false) {
  message.textContent = text;
  message.classList.toggle("is-info", isInfo);
  message.hidden = false;
}

form.addEventListener("submit", async (event) => {
  event.preventDefault();

  if (!form.checkValidity()) {
    form.reportValidity();
    return;
  }

  message.hidden = true;
  submitButton.disabled = true;

  try {
    const data = await Api.session.login(form.login.value.trim(), form.password.value, form.remember.checked);
    location.href = data.panel;
  } catch (error) {
    showMessage(error.message);
    form.password.value = "";
    submitButton.disabled = false;
  }
});

// Cookie "Recordar mi usuario"
const rememberedUser = getCookie("medicitas_usuario");
if (rememberedUser) {
  form.login.value = rememberedUser;
  form.remember.checked = true;
  form.password.focus();
}

// Si ya hay sesión, se manda directo a su panel
Api.session.current().then((data) => {
  if (data.user) {
    location.href = data.panel;
  }
});

if (location.search.includes("registro=ok")) {
  showMessage("Cuenta creada. Ya puedes iniciar sesión.", true);
}
