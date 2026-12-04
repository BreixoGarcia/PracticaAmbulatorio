

document.addEventListener('DOMContentLoaded', () => {
    // Elementos del DOM: Secciones principales
    const selectorPerfil = document.getElementById('selectorPerfil');
    const secFormPaciente = document.getElementById('secFormPaciente');
    const secFormMedico = document.getElementById('secFormMedico');

    // Elementos del DOM: Tarjetas de selección
    const cardPaciente = document.getElementById('cardPaciente');
    const cardMedico = document.getElementById('cardMedico');

    // Elementos del DOM: Botones para regresar al selector
    const btnVolverPaciente = document.getElementById('btnVolverPaciente');
    const btnVolverMedico = document.getElementById('btnVolverMedico');

    // Elementos del DOM: Formularios de acceso
    const formLoginPaciente = document.getElementById('formLoginPaciente');
    const formLoginMedico = document.getElementById('formLoginMedico');

    
    function mostrarFormulario(perfil) {
        selectorPerfil.classList.add('hidden');
        if (perfil === 'paciente') {
            secFormPaciente.classList.remove('hidden');
        } else if (perfil === 'medico') {
            secFormMedico.classList.remove('hidden');
        }
    }

    /**
     * Oculta ambos formularios de inicio de sesión y reactiva la vista inicial de tarjetas.
     */
    function volverATarjetas() {
        secFormPaciente.classList.add('hidden');
        secFormMedico.classList.add('hidden');
        selectorPerfil.classList.remove('hidden');
    }

    // Escuchadores de eventos para la selección de perfil
    cardPaciente.addEventListener('click', () => mostrarFormulario('paciente'));
    cardMedico.addEventListener('click', () => mostrarFormulario('medico'));

    // Escuchadores de eventos para volver atrás desde los formularios
    btnVolverPaciente.addEventListener('click', volverATarjetas);
    btnVolverMedico.addEventListener('click', volverATarjetas);

    // Evento de envío para el formulario del paciente
    formLoginPaciente.addEventListener('submit', (e) => {
        e.preventDefault();
        
        // Redirección a la vista HTML del paciente
        window.location.href = 'html/paciente.html';
    });

    // Evento de envío para el formulario del médico
    formLoginMedico.addEventListener('submit', (e) => {
        e.preventDefault();
        
        // Redirección a la vista HTML del médico
        window.location.href = 'html/medico.html';
    });
});