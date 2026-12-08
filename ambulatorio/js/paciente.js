document.addEventListener('DOMContentLoaded', () => {

    // Info paciente
    const nombre = document.getElementById('nombre');
    const dni = document.getElementById('dni');
    const grupoSangre = document.getElementById('grupoSangre');

    // Info citas
    const contenedorCitas = document.getElementById('contenedorCitas');

    // Info medicamentos
    const contenedorMedicacion = document.getElementById('contenedorMedicacion');

    // Info consultas anteriores
    const contenedorConsultasPasadas = document.getElementById('contenedorConsultasPasadas');
    const infoConsultaAnterior = document.getElementById('infoConsultaAnterior');

    // Boton para pedir citas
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

    /**
     * Carga el resumen del paciente desde el backend (perfil, citas, medicación, consultas)
     */
    async function cargarDatosPaciente() {
        try {
            const respuesta = await fetch('../php/PUBLIC/API/paciente.php?accion=resumen');
            const resultado = await respuesta.json();

            // Si no hay sesión activa, redirige al login
            if (!resultado.ok) {
                window.location.href = '../index.html';
                return;
            }

            const { paciente, citas, consultas, medicacion, medicos } = resultado.datos;

            // 1. Rellenar información del Header
            nombre.textContent = paciente.nombre_apellido;
            dni.textContent = `DNI: ${paciente.dni}`;
            grupoSangre.textContent = `Fecha Nac: ${paciente.fecha_nacimiento} (${paciente.sexo})`;

            // 2. Cargar Próximas Citas
            renderizarCitas(citas);

            // 3. Cargar Medicación Actual
            renderizarMedicacion(medicacion);

            // 4. Cargar Consultas Pasadas
            renderizarConsultasPasadas(consultas);

            // 5. Cargar lista de médicos en el selector (Cabecera por defecto)
            renderizarMedicos(medicos);

        } catch (error) {
            console.error('Error al cargar la información del paciente:', error);
        }
    }

    /**
     * Renderiza la lista de citas pendientes en su contenedor
     */
    function renderizarCitas(listaCitas) {
        contenedorCitas.innerHTML = '<h3>Próximas Citas</h3>';
        if (!listaCitas || listaCitas.length === 0) {
            contenedorCitas.innerHTML += '<p>No tiene citas pendientes.</p>';
            return;
        }

        listaCitas.forEach(c => {
            const div = document.createElement('div');
            div.className = 'cita-item';
            div.style.marginBottom = '10px';
            div.innerHTML = `
                <label><strong>ID:</strong> ${c.id}</label><br>
                <label><strong>Doctor:</strong> ${c.medico}</label><br>
                <label><strong>Fecha:</strong> ${c.fecha}</label><br>
            `;
            contenedorCitas.appendChild(div);
        });
    }

    /**
     * Renderiza la lista de tratamientos de medicación activos
     */
    function renderizarMedicacion(listaMedicacion) {
        contenedorMedicacion.innerHTML = '<h3>Medicación Actual</h3>';
        if (!listaMedicacion || listaMedicacion.length === 0) {
            contenedorMedicacion.innerHTML += '<p>No tiene medicación activa.</p>';
            return;
        }

        listaMedicacion.forEach(m => {
            const div = document.createElement('div');
            div.className = 'medicamento-item';
            div.style.marginBottom = '10px';
            div.innerHTML = `
                <label><strong>Medicamento:</strong> ${m.medicamento}</label><br>
                <label><strong>Posología:</strong> ${m.posologia}</label><br>
                <label><strong>Fecha límite de toma:</strong> ${m.fecha_fin}</label><br>
            `;
            contenedorMedicacion.appendChild(div);
        });
    }

    /**
     * Renderiza las consultas pasadas y les añade el evento click para ver el detalle
     */
    function renderizarConsultasPasadas(listaConsultas) {
        contenedorConsultasPasadas.innerHTML = '<h3>Consultas Anteriores</h3>';
        if (!listaConsultas || listaConsultas.length === 0) {
            contenedorConsultasPasadas.innerHTML += '<p>No hay historial de consultas anteriores.</p>';
            return;
        }

        listaConsultas.forEach(c => {
            const div = document.createElement('div');
            div.className = 'consulta-item';
            div.style.cursor = 'pointer';
            div.style.padding = '5px 0';
            div.style.borderBottom = '1px solid #ccc';
            div.innerHTML = `<span><strong>Id:</strong> ${c.id}</span> - <span><strong>Fecha:</strong> ${c.fecha}</span> <em>(Haz clic para ver detalle)</em>`;
            
            // Evento click al pulsar en una consulta anterior
            div.addEventListener('click', () => {
                cargarDetalleConsulta(c.id);
            });

            contenedorConsultasPasadas.appendChild(div);
        });
    }

    /**
     * Pide a la API el detalle de una consulta seleccionada y renderiza la información e informe PDF
     */
    async function cargarDetalleConsulta(idConsulta) {
        if (!infoConsultaAnterior) return;

        infoConsultaAnterior.innerHTML = '<p><em>Cargando detalle de la consulta...</em></p>';

        try {
            const respuesta = await fetch(`../php/PUBLIC/API/paciente.php?accion=consulta&id=${idConsulta}`);
            const resultado = await respuesta.json();

            if (resultado.ok) {
                const c = resultado.datos;

                let htmlDetalle = `
                    <div style="background-color: #f9f9f9; padding: 15px; border: 1px solid #ccc; margin-top: 15px;">
                        <h4>Detalle de Consulta #${c.id} (${c.fecha})</h4>
                        <p><strong>Médico:</strong> ${c.medico} (${c.especialidad})</p>
                        <p><strong>Sintomatología:</strong> ${c.sintomatologia || 'Sin registrar'}</p>
                        <p><strong>Diagnóstico:</strong> ${c.diagnostico || 'Pendiente de registrar'}</p>
                `;

                // Renderizar recetas y botón de impresión / descarga informe (PDF)
                if (c.recetas && c.recetas.length > 0) {
                    htmlDetalle += `<h5>Recetas prescritas:</h5><ul>`;
                    c.recetas.forEach(r => {
                        htmlDetalle += `
                            <li>
                                <strong>${r.medicamento}</strong>: ${r.cantidad}, ${r.frecuencia} 
                                (${r.cronica ? 'Tratamiento Crónico' : r.dias + ' días'})
                            </li>
                        `;
                    });
                    htmlDetalle += `</ul>`;
                    htmlDetalle += `<button type="button" onclick="window.print()">Imprimir / Guardar informe (PDF)</button>`;
                } else {
                    htmlDetalle += `<p><em>No se prescribió medicación en esta consulta.</em></p>`;
                }

                htmlDetalle += `</div>`;
                infoConsultaAnterior.innerHTML = htmlDetalle;
            } else {
                alert(resultado.mensaje || 'No se pudo obtener el detalle de la consulta');
                infoConsultaAnterior.innerHTML = '';
            }
        } catch (error) {
            console.error('Error al obtener detalle de la consulta:', error);
            alert('Error de conexión con el servidor');
            infoConsultaAnterior.innerHTML = '';
        }
    }

    /**
     * Rellena las opciones del select con los médicos asignados al paciente
     */
    function renderizarMedicos(listaMedicos) {
        selectMedicos.innerHTML = '';
        listaMedicos.forEach(m => {
            const option = document.createElement('option');
            option.value = m.id;
            option.textContent = `${m.nombre} (${m.especialidad})`;
            
            // El médico de cabecera/familia queda seleccionado por defecto
            if (m.es_cabecera) {
                option.selected = true;
            }
            selectMedicos.appendChild(option);
        });
    }

    // Enviar la cita al pulsar "Confirmar Cita"
    btnConfirmarCita.addEventListener('click', async (e) => {
        e.preventDefault();
        
        // Validación de fecha previa al registro
        if (validarFechaCita(fechaCita.value)) {
            try {
                const respuesta = await fetch('../php/PUBLIC/API/paciente.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        accion: 'pedir_cita',
                        id_medico: selectMedicos.value,
                        fecha: fechaCita.value,
                        sintomatologia: areaSintomas.value
                    })
                });

                const resultado = await respuesta.json();

                if (resultado.ok) {
                    alert('Cita solicitada correctamente');
                    contenedorPedirCita.hidden = true;
                    areaSintomas.value = '';
                    cargarDatosPaciente();
                } else {
                    alert(resultado.mensaje || 'No se pudo registrar la cita');
                }
            } catch (error) {
                console.error('Error al registrar cita:', error);
                alert('Error de conexión con el servidor');
            }
        }
    });

    // Iniciar la carga inicial de datos
    cargarDatosPaciente();
});

// VALIDACIÓN DE LA FECHA DEL CALENDARIO

function validarFechaCita(fechaString) {
    if (!fechaString) {
        alert("Por favor, seleccione una fecha.");
        return false;
    }

    const hoy = new Date();
    hoy.setHours(0, 0, 0, 0);

    const [year, month, day] = fechaString.split('-').map(Number);
    const fechaSeleccionada = new Date(year, month - 1, day);

    if (fechaSeleccionada < hoy) {
        alert("Fecha no válida");
        return false;
    }

    const diaSemana = fechaSeleccionada.getDay();
    if (diaSemana === 0 || diaSemana === 6) {
        alert("Por favor, elija un día laborable");
        return false;
    }

    const limite30Dias = new Date(hoy);
    limite30Dias.setDate(hoy.getDate() + 30);

    if (fechaSeleccionada > limite30Dias) {
        alert("Tan malo no estarás. Pide una fecha como máximo 30 días en el futuro");
        return false;
    }

    return true;
}