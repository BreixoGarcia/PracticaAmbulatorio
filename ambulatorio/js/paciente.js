document.addEventListener('DOMContentLoaded', () => {

    //Info paciente
    const nombre = document.getElementById('nombre');
    const dni = document.getElementById('dni');
    const grupoSangre = document.getElementById('grupoSangre');

    //info citas
    const contenedorCitas = document.getElementById('contenedorCitas');
    const cita = document.getElementById('cita');

    //info medicamentos
    const contenedorMedicacion = document.getElementById('contenedorMedicacion');
    const medicamento = document.getElementById('medicamento');

    //info consultas anteriores
    const contenedorConsultasPasadas = document.getElementById('contenedorConsultasPasadas');
    const consultaAnterior = document.getElementById('consultaAnterior');
    const infoConsultaAnterior = document.getElementById('infoConsultaAnterior');

    //boton para pedir citas
    const btnMostrarPedirCita = document.getElementById('btnMostrarPedirCita');
    
    // Sección del formulario desplegable
    const contenedorPedirCita = document.getElementById('contenedorPedirCita');
    const selectMedicos = document.getElementById('selectMedicos');
    const fechaCita = document.getElementById('fechaCita');
    const areaSintomas = document.getElementById('areaSintomas');
    
    // Botón para confirmar y registrar la cita
    const btnConfirmarCita = document.getElementById('btnConfirmarCita'); 

    

    // Mostrar / Ocultar formulario al pulsar "PEDIR CITA"
    btnMostrarPedirCita.addEventListener('click', () => {
        contenedorPedirCita.hidden = !contenedorPedirCita.hidden;
    });

    // Enviar la cita al pulsar "Confirmar Cita"
    btnConfirmarCita.addEventListener('click', (e) => {
        e.preventDefault();
        
        // Validación de fecha previa al registro
        if (validarFechaCita(fechaCita.value)) {
            console.log("Datos de la cita:", {
                medico: selectMedicos.value,
                fecha: fechaCita.value,
                sintomas: areaSintomas.value
            });
        }
    });
});



//VALIDACIÓN DE LA FECHA DEL CALENDARIO

function validarFechaCita(fechaString) {
    //Si está vacio
    if (!fechaString) {
        alert("Por favor, seleccione una fecha.");
        return false;
    }

    //La fecha de hoy
    const hoy = new Date();
    hoy.setHours(0, 0, 0, 0);

    const [year, month, day] = fechaString.split('-').map(Number);
    const fechaSeleccionada = new Date(year, month - 1, day);

    // Fecha anterior a hoy
    if (fechaSeleccionada < hoy) {
        alert("Fecha no válida");
        return false;
    }

    // Fin de semana
    const diaSemana = fechaSeleccionada.getDay();
    if (diaSemana === 0 || diaSemana === 6) {
        alert("Por favor, elija un día laborable");
        return false;
    }

    // Límite de 30 días
    const limite30Dias = new Date(hoy);
    limite30Dias.setDate(hoy.getDate() + 30);

    if (fechaSeleccionada > limite30Dias) {
        alert("Tan malo no estarás. Pide una fecha como máximo 30 días en el futuro");
        return false;
    }

    return true;
}