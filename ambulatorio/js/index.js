document.addEventListener("DOMContentLoaded", () => {
    // Elementos del DOM: Secciones principales
    const selectorPerfil = document.getElementById("selectorPerfil");
    const secFormPaciente = document.getElementById("secFormPaciente");
    const secFormMedico = document.getElementById("secFormMedico");

    // Elementos del DOM: Tarjetas de selección
    const cardPaciente = document.getElementById("cardPaciente");
    const cardMedico = document.getElementById("cardMedico");

    // Elementos del DOM: Botones para regresar al selector
    const btnVolverPaciente = document.getElementById("btnVolverPaciente");
    const btnVolverMedico = document.getElementById("btnVolverMedico");

    // Elementos del DOM: Formularios de acceso
    const formLoginPaciente = document.getElementById("formLoginPaciente");
    const formLoginMedico = document.getElementById("formLoginMedico");

    // Elementos del DOM: Campos e indicadores de error para Paciente
    const inputNombreP = document.getElementById("nombrePaciente");
    const spanNombreP = document.getElementById("errorNombrePaciente");

    const inputDniP = document.getElementById("dniPaciente");
    const spanDniP = document.getElementById("errorDniPaciente");

    const inputPassP = document.getElementById("passwordPaciente");
    const spanPassP = document.getElementById("errorPasswordPaciente");

    // Elementos del DOM: Campos e indicadores de error para Médico
    const inputNombreM = document.getElementById("nombreMedico");
    const spanNombreM = document.getElementById("errorNombreMedico");

    const inputPassM = document.getElementById("passwordMedico");
    const spanPassM = document.getElementById("errorPasswordMedico");

    /**
     * Muestra el formulario según el perfil pulsado
     */
    function mostrarFormulario(perfil) {
        selectorPerfil.classList.add("hidden");
        if (perfil === "paciente") {
            secFormPaciente.classList.remove("hidden");
        } else if (perfil === "medico") {
            secFormMedico.classList.remove("hidden");
        }
    }

    /**
     * Oculta los formularios de inicio de sesión y reactiva la vista inicial de tarjetas.
     */
    function volverATarjetas() {
        secFormPaciente.classList.add("hidden");
        secFormMedico.classList.add("hidden");
        selectorPerfil.classList.remove("hidden");
    }

    // Escuchadores de eventos para la selección de perfil
    cardPaciente.addEventListener("click", () => mostrarFormulario("paciente"));
    cardMedico.addEventListener("click", () => mostrarFormulario("medico"));

    // Escuchadores de eventos para volver atrás desde los formularios
    btnVolverPaciente.addEventListener("click", volverATarjetas);
    btnVolverMedico.addEventListener("click", volverATarjetas);

    // Eventos en tiempo real para el formulario de Paciente (blur para validar, input para limpiar error)
    inputNombreP.addEventListener("blur", () =>
        validarNombre(inputNombreP, spanNombreP),
    );
    inputNombreP.addEventListener("input", () =>
        limpiarError(inputNombreP, spanNombreP),
    );

    inputDniP.addEventListener("blur", () => validarDNI(inputDniP, spanDniP));
    inputDniP.addEventListener("input", () => limpiarError(inputDniP, spanDniP));

    inputPassP.addEventListener("blur", () =>
        validarPassword(inputPassP, spanPassP),
    );
    inputPassP.addEventListener("input", () =>
        limpiarError(inputPassP, spanPassP),
    );

    // Eventos en tiempo real para el formulario de Médico (blur para validar, input para limpiar error)
    inputNombreM.addEventListener("blur", () =>
        validarNombre(inputNombreM, spanNombreM),
    );
    inputNombreM.addEventListener("input", () =>
        limpiarError(inputNombreM, spanNombreM),
    );

    inputPassM.addEventListener("blur", () =>
        validarPassword(inputPassM, spanPassM),
    );
    inputPassM.addEventListener("input", () =>
        limpiarError(inputPassM, spanPassM),
    );

    // Evento de envío para el formulario del paciente (autenticación con PHP)
    formLoginPaciente.addEventListener("submit", async (e) => {
        e.preventDefault();

        // Validar formato en cliente antes de enviar
        const nombreValido = validarNombre(inputNombreP, spanNombreP);
        const dniValido = validarDNI(inputDniP, spanDniP);
        const passValida = validarPassword(inputPassP, spanPassP);

        if (nombreValido && dniValido && passValida) {
            try {
                // Enviar datos en JSON al endpoint PHP
                const respuesta = await fetch("php/PUBLIC/API/login.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({
                        identificador: inputDniP.value.trim(),
                        contrasena: inputPassP.value,
                        rol: "paciente"
                    })
                });

                const resultado = await respuesta.json();

                // Si PHP devuelve ok = true, la sesión fue creada correctamente
                if (resultado.ok) {
                    window.location.href = "html/paciente.html";
                } else {
                    // Si las credenciales fallan, mostramos el mensaje que viene del backend
                    mostrarError(inputPassP, spanPassP, resultado.mensaje || "Credenciales incorrectas");
                }
            } catch (error) {
                console.error("Error de conexión:", error);
                mostrarError(inputPassP, spanPassP, "Error de conexión con el servidor");
            }
        }
    });

    // Evento de envío para el formulario del médico (autenticación con PHP)
    formLoginMedico.addEventListener("submit", async (e) => {
        e.preventDefault();

        // Validar formato en cliente antes de enviar
        const nombreValido = validarNombre(inputNombreM, spanNombreM);
        const passValida = validarPassword(inputPassM, spanPassM);

        if (nombreValido && passValida) {
            try {
                // Enviar datos en JSON al endpoint PHP
                const respuesta = await fetch("php/PUBLIC/API/login.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({
                        identificador: inputNombreM.value.trim(), // En PHP el identificador del médico es su ID numérico
                        contrasena: inputPassM.value,
                        rol: "medico"
                    })
                });

                const resultado = await respuesta.json();

                // Si PHP devuelve ok = true, redirigimos
                if (resultado.ok) {
                    window.location.href = "html/medico.html";
                } else {
                    mostrarError(inputPassM, spanPassM, resultado.mensaje || "Credenciales incorrectas");
                }
            } catch (error) {
                console.error("Error de conexión:", error);
                mostrarError(inputPassM, spanPassM, "Error de conexión con el servidor");
            }
        }
    });
});


/* ---FUNCIONES PARA LAS VALIDACIONES--- */

/**
 * Muestra el texto de error en el span y resalta el input
 */
function mostrarError(inputElement, spanElement, mensaje) {
    spanElement.textContent = mensaje;
    inputElement.classList.add("input-invalid");
}

/**
 * Limpia el texto del span y elimina el resalte del input
 */
function limpiarError(inputElement, spanElement) {
    spanElement.textContent = "";
    inputElement.classList.remove("input-invalid");
}

/**
 * Valida que el nombre no esté vacío
 */
function validarNombre(inputElement, spanElement) {
    const valor = inputElement.value.trim();
    if (valor === "") {
        mostrarError(
            inputElement,
            spanElement,
            "El nombre completo es obligatorio.",
        );
        return false;
    }
    limpiarError(inputElement, spanElement);
    return true;
}

/**
 * Valida el formato del DNI (8 dígitos y 1 letra)
 */
function validarDNI(inputElement, spanElement) {
    const valor = inputElement.value.trim();
    const regexDNI = /^[0-9]{8}[A-Za-z]$/;

    if (valor === "") {
        mostrarError(inputElement, spanElement, "El DNI es obligatorio.");
        return false;
    }
    if (!regexDNI.test(valor)) {
        mostrarError(
            inputElement,
            spanElement,
            "Formato inválido. Debe incluir 8 números y 1 letra.",
        );
        return false;
    }
    limpiarError(inputElement, spanElement);
    return true;
}

/**
 * Valida la longitud mínima de la contraseña
 */
function validarPassword(inputElement, spanElement) {
    const valor = inputElement.value;
    if (valor === "") {
        mostrarError(inputElement, spanElement, "La contraseña es obligatoria.");
        return false;
    }
    if (valor.length < 4) {
        mostrarError(
            inputElement,
            spanElement,
            "La contraseña debe tener al menos 4 caracteres.",
        );
        return false;
    }
    limpiarError(inputElement, spanElement);
    return true;
}