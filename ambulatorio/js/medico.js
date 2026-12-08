
document.addEventListener('DOMContentLoaded', () => {

    // Elementos del DOM
    const nombre = document.getElementById('nombre');
    const especialidad = document.getElementById('especialidad');
    const consultasSemana = document.getElementById('consultasSemana');
    const contenedorConsultasHoy = document.getElementById('contenedorConsultasHoy');

    /**
     * Carga el resumen del médico autenticado (perfil, total semana y citas de hoy)
     */
    async function cargarAgendaMedico() {
        try {
            const respuesta = await fetch('../php/PUBLIC/API/medico.php?accion=resumen');
            const resultado = await respuesta.json();

            // Si no hay sesión de médico activa, redirige al login
            if (!resultado.ok) {
                window.location.href = '../index.html';
                return;
            }

            const { medico, consultas_semana, consultas_hoy } = resultado.datos;

            //Datos personales del médico
            if (nombre) nombre.textContent = medico.nombre_apellido;
            if (especialidad) especialidad.textContent = `Especialidad: ${medico.especialidad}`;

            //Total de consultas en los próximos 7 días
            if (consultasSemana) {
                consultasSemana.textContent = `Consultas programadas (próximos 7 días): ${consultas_semana}`;
            }

            //Renderizar consultas de hoy
            renderizarConsultasHoy(consultas_hoy);

        } catch (error) {
            console.error('Error al cargar la agenda del médico:', error);
        }
    }

    /**
     * Renderiza el listado de consultas de hoy
     */
    function renderizarConsultasHoy(listaConsultas) {
        if (!contenedorConsultasHoy) return;

        contenedorConsultasHoy.innerHTML = '<h3>Consultas de Hoy</h3>';

        if (!listaConsultas || listaConsultas.length === 0) {
            contenedorConsultasHoy.innerHTML += '<p>No tiene consultas programadas para hoy.</p>';
            return;
        }

        listaConsultas.forEach(c => {
            const sintomasExtracto = c.sintomatologia ? c.sintomatologia : 'Sin síntomas registrados';

            const div = document.createElement('div');
            div.className = 'consulta-hoy-item';

            div.innerHTML = `
                <p><strong>Cita #${c.id_cita}</strong> | <strong>Paciente:</strong> ${c.paciente}</p>
                <p><strong>Síntomas (extracto):</strong> ${sintomasExtracto}</p>
                <p><strong>Estado:</strong> <span style="color: ${c.estado === 'realizada' ? 'green' : 'orange'}">${c.estado.toUpperCase()}</span></p>
                <button type="button" class="btn-pasar-consulta" data-id="${c.id_cita}">Pasar Consulta</button>
            `;

            // Redirección en la misma pestaña
            const btnPasar = div.querySelector('.btn-pasar-consulta');
                btnPasar.addEventListener('click', () => {
                    window.location.href = `consulta.html?id=${c.id_cita}`;
            });

            contenedorConsultasHoy.appendChild(div);
        });
    }

    // Carga inicial
    cargarAgendaMedico();
});