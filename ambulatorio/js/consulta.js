
document.addEventListener('DOMContentLoaded', () => {

    // Extraer parámetro ID de la consulta de la URL
    const urlParams = new URLSearchParams(window.location.search);
    const idCita = urlParams.get('id');

    // Botón volver
    const btnVolver = document.getElementById('btnVolver');

    // Elementos del DOM para datos no editables
    const nombreMedico = document.getElementById('nombreMedico');
    const nombrePaciente = document.getElementById('nombrePaciente');
    const idPaciente = document.getElementById('idPaciente');
    const fechaCita = document.getElementById('fechaCita');

    // Formulario principal
    const formConsulta = document.getElementById('formConsulta');
    const areaSintomas = document.getElementById('areaSintomas');
    const diagnostico = document.getElementById('diagnostico');

    // Campos de medicación
    const selectMedicamento = document.getElementById('selectMedicamento');
    const medCantidad = document.getElementById('medCantidad');
    const medFrecuencia = document.getElementById('medFrecuencia');
    const medDias = document.getElementById('medDias');
    const medCronica = document.getElementById('medCronica');
    const btnAgregarReceta = document.getElementById('btnAgregarReceta');
    const ulRecetas = document.getElementById('ulRecetas');

    // Sección derivar a especialista
    const selectEspecialista = document.getElementById('selectEspecialista');
    const fechaDerivacion = document.getElementById('fechaDerivacion');
    const sintomasDerivacion = document.getElementById('sintomasDerivacion');

    // Array interno para acumular la lista de recetas
    const listaMedicamentosArray = [];

    // Redirección al pulsar Volver
    btnVolver.addEventListener('click', () => {
        window.location.href = 'medico.html';
    });

    if (!idCita) {
        alert('No se especificó ninguna consulta para atender.');
        window.location.href = 'medico.html';
        return;
    }

    // Al marcar/desmarcar crónica, deshabilitar el input de días
    medCronica.addEventListener('change', () => {
        if (medCronica.checked) {
            medDias.value = '';
            medDias.disabled = true;
        } else {
            medDias.disabled = false;
        }
    });

    /**
     * Carga el detalle de la consulta desde la API
     */
    async function cargarDetalleConsulta() {
        try {
            // 1. Petición GET del detalle de la consulta
            const respuesta = await fetch(`../php/PUBLIC/API/consulta.php?id=${idCita}`);
            const resultado = await respuesta.json();

            if (!resultado.ok) {
                alert(resultado.mensaje || 'Error al obtener los datos de la consulta');
                window.location.href = 'medico.html';
                return;
            }

            const c = resultado.datos;

            // Rellenar cabecera con datos no editables
            nombreMedico.textContent = `Médico: ${c.medico || 'Médico'}`;
            nombrePaciente.textContent = `Paciente: ${c.paciente || 'Paciente'}`;
            idPaciente.textContent = `ID Paciente: ${c.id_paciente || '-'}`;
            fechaCita.textContent = c.fecha || '-';

            // Rellenar sintomatología previa (editable por el médico)
            areaSintomas.value = c.sintomatologia || '';

            // 2. Cargar lista de medicamentos de la BD en el desplegable
            cargarMedicamentosBD();

            // 3. Cargar la lista de otros médicos especialistas para derivación
            cargarEspecialistasBD();

        } catch (error) {
            console.error('Error al cargar la consulta:', error);
            alert('Error de conexión al cargar la consulta.');
        }
    }

    /**
     * Rellena el select de medicamentos con los medicamentos existentes en la BD
     */
    function cargarMedicamentosBD() {
        selectMedicamento.innerHTML = '<option value="">-- Seleccione un medicamento --</option>';
        
        // Medicamentos según la tabla 'medicamento' de la base de datos
        const medicamentosBD = ['Medicamento A', 'Medicamento B', 'Medicamento C'];

        medicamentosBD.forEach(nombreMed => {
            const opt = document.createElement('option');
            opt.value = nombreMed;
            opt.textContent = nombreMed;
            selectMedicamento.appendChild(opt);
        });
    }

    /**
     * Pide a la API la lista del resto de médicos para el desplegable de derivación
     */
    async function cargarEspecialistasBD() {
        try {
            const respuesta = await fetch('../php/PUBLIC/API/consulta.php?accion=especialistas');
            const resultado = await respuesta.json();

            if (resultado.ok && Array.isArray(resultado.datos)) {
                selectEspecialista.innerHTML = '<option value="">-- Ninguna derivación --</option>';
                resultado.datos.forEach(m => {
                    const opt = document.createElement('option');
                    opt.value = m.id;
                    opt.textContent = `${m.nombre} (${m.especialidad})`;
                    selectEspecialista.appendChild(opt);
                });
            }
        } catch (error) {
            console.error('Error al cargar la lista de especialistas:', error);
        }
    }

    /**
     * Validación y adición de medicación a la lista visible
     */
    btnAgregarReceta.addEventListener('click', () => {
        const medSeleccionado = selectMedicamento.value;
        const cantidadVal = medCantidad.value.trim();
        const frecuenciaVal = medFrecuencia.value.trim();
        const esCronica = medCronica.checked;
        const diasVal = medDias.value.trim();

        // Regla 1: Debe seleccionar un medicamento
        if (!medSeleccionado) {
            alert('Debe seleccionar un medicamento de la lista.');
            return;
        }

        // Regla 2: Cantidad y frecuencia obligatorias
        if (!cantidadVal || !frecuenciaVal) {
            alert('Los campos de cantidad y frecuencia son obligatorios.');
            return;
        }

        // Regla 3: Menos de 100 caracteres
        if (cantidadVal.length >= 100 || frecuenciaVal.length >= 100) {
            alert('La cantidad y la frecuencia deben tener menos de 100 caracteres.');
            return;
        }

        // Regla 4: Días obligatorios si no es crónica (365 días si es crónica)
        let diasNum = 365;
        if (!esCronica) {
            if (!diasVal || isNaN(diasVal) || parseInt(diasVal, 10) <= 0) {
                alert('Si no es un tratamiento crónico, debe indicar el número de días.');
                return;
            }
            diasNum = parseInt(diasVal, 10);
        }

        // Objeto según estructura exacta que espera validar_receta() en APP/medicamentos.php
        listaMedicamentosArray.push({
            medicamento: medSeleccionado,
            cantidad: cantidadVal,
            frecuencia: frecuenciaVal,
            dias: diasNum,
            cronica: esCronica
        });

        actualizarListaRecetasDOM();

        // Limpiar campos
        selectMedicamento.value = '';
        medCantidad.value = '';
        medFrecuencia.value = '';
        medDias.value = '';
        medDias.disabled = false;
        medCronica.checked = false;
    });

    /**
     * Muestra en pantalla las recetas agregadas
     */
    function actualizarListaRecetasDOM() {
        ulRecetas.innerHTML = '';

        if (listaMedicamentosArray.length === 0) {
            ulRecetas.innerHTML = '<li><em>No hay medicamentos añadidos aún.</em></li>';
            return;
        }

        listaMedicamentosArray.forEach((r, index) => {
            const li = document.createElement('li');
            li.style.marginBottom = '5px';
            li.innerHTML = `
                <strong>${r.medicamento}</strong> - Posología: ${r.cantidad}, ${r.frecuencia} 
                | Duración: <strong>${r.cronica ? '365 días (Crónico)' : r.dias + ' días'}</strong> 
                <button type="button" data-index="${index}" class="btn-eliminar-receta" style="margin-left:10px;">Eliminar</button>
            `;
            ulRecetas.appendChild(li);
        });

        // Eventos para eliminar medicamentos añadidos
        document.querySelectorAll('.btn-eliminar-receta').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const idx = e.target.getAttribute('data-index');
                listaMedicamentosArray.splice(idx, 1);
                actualizarListaRecetasDOM();
            });
        });
    }

    /**
     * Valida la fecha de derivación al especialista hasta 90 días
     */
    function validarFechaDerivacion(fechaString) {
        if (!fechaString) {
            alert("Por favor, seleccione una fecha para la derivación.");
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

        const limite90Dias = new Date(hoy);
        limite90Dias.setDate(hoy.getDate() + 90);

        if (fechaSeleccionada > limite90Dias) {
            alert("La fecha no puede superar los 3 meses de antelación");
            return false;
        }

        return true;
    }

    /**
     * Envío final POST a consulta.php
     */
    formConsulta.addEventListener('submit', async (e) => {
        e.preventDefault();

        const textoDiagnostico = diagnostico.value.trim();
        if (!textoDiagnostico) {
            alert('El campo de diagnóstico es obligatorio.');
            return;
        }

        let datosDerivacion = null;

        // Si hay especialista seleccionado, construimos el objeto 'derivacion'
        if (selectEspecialista.value) {
            if (!validarFechaDerivacion(fechaDerivacion.value)) {
                return;
            }
            datosDerivacion = {
                id_medico: parseInt(selectEspecialista.value, 10),
                fecha: fechaDerivacion.value,
                motivo: sintomasDerivacion.value.trim()
            };
        }

        try {
            // Cuerpo de la petición POST que espera PUBLIC/API/consulta.php
            const cuerpoPeticion = {
                id_consulta: parseInt(idCita, 10),
                diagnostico: textoDiagnostico,
                sintomatologia: areaSintomas.value.trim(),
                medicamentos: listaMedicamentosArray,
                derivacion: datosDerivacion
            };

            const respuesta = await fetch('../php/PUBLIC/API/consulta.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(cuerpoPeticion)
            });

            const resultado = await respuesta.json();

            if (resultado.ok) {
                alert('Consulta registrada correctamente');
                window.location.href = 'medico.html';
            } else {
                alert(resultado.mensaje || 'Los datos de la consulta no son válidos');
                if (resultado.errores && resultado.errores.length > 0) {
                    console.error('Errores reportados por la API:', resultado.errores);
                }
            }
        } catch (error) {
            console.error('Error al registrar la consulta:', error);
            alert('Error de conexión con el servidor');
        }
    });

    // Iniciar la carga al entrar a la página
    cargarDetalleConsulta();
});