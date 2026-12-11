# Pendientes del sistema

Sistema integral de gestión interna – Facultad de Odontología
Última actualización: 10 de diciembre de 2026

## Hecho

### Base del sistema
- **Administración general:** usuarios (con varios roles), roles, permisos, departamentos y coordinaciones, parámetros generales y catálogos.
- **Cuentas:** no hay registro público (`/register` está desactivado); las cuentas las crea Administración desde Usuarios. Una cuenta desactivada no puede iniciar sesión y, si ya tenía sesión abierta, se cierra en la siguiente petición. Se registra el último acceso. Desde Usuarios se puede activar o desactivar una cuenta y enviar el enlace para restablecer la contraseña.
- **Selector de rol:** el menú lateral y los permisos de las rutas se toman del rol elegido.
- **Panel (Dashboard):** indicadores según los permisos de cada usuario, por ejemplo:
  - alumnos y docentes activos, grupos del periodo,
  - citas, sesiones clínicas y cobros del día,
  - revisiones pendientes, incidencias abiertas,
  - artículos bajo el mínimo, lotes por caducar, adeudos vencidos, cuentas desactivadas.

  Además muestra las listas de citas y sesiones de hoy, las incidencias abiertas y los equipos con mantenimiento próximo o vencido.
- **Personas:** registro único con perfiles de alumno, docente, administrativo y paciente. Tiene búsqueda para selectores.
- **Seeders:** permisos, roles, menú, catálogos, parámetros, departamentos, especialidades, áreas y periodos.

### Académico
- **Programas académicos:** programas, especialidades, generaciones, periodos, planes académicos (asignaturas por semestre y módulos) y asignaturas.
- **Alumnos:** inscripción interna, situación ante la universidad por periodo con comprobantes, bajas, egresos e historial.
- **Docentes:** expediente con grados, certificaciones, experiencia, disponibilidad, especialidades y áreas de conocimiento.
- **Grupos y horarios:** grupos por periodo, materias, docentes y horario semanal con validación de choques (aula, docente y grupo). Vista "Armar horario" (`/admin/groups/{id}/planner`, permiso `schedules.edit`): cuadrícula donde se arrastra para crear bloques, con la disponibilidad aprobada del docente, sus clases en otros grupos, huecos del grupo, horas programadas contra las del plan (teoría + práctica del semestre entre las semanas del periodo) y docentes ordenados por si pueden darla (área de conocimiento) y si les queda el horario. Es la única forma de capturar horarios y docentes: la vista del grupo ya no tiene "Agregar horario" ni "Cambiar docente" (pedido del usuario, 10 de diciembre de 2026); ahí solo se consulta el horario y se asignan o quitan materias.
- **Materias del grupo desde el plan de estudios (10 de diciembre de 2026):** el grupo tiene su plan (`academic_groups.study_plan_id`; la migración se lo puso a los grupos que ya existían según el plan de sus alumnos). Al crear un grupo se elige el plan, el formulario muestra las materias del semestre y se cargan solas sin docente (`App\Support\GroupSubjects`); después se abre "Armar horario". En la vista del grupo, "Cargar materias del plan" agrega las que falten. Las asignaturas tienen áreas de conocimiento (`knowledge_area_subject`): la puede dar el docente que tenga alguna, y "Armar horario" lista a esos docentes con sus horas libres y si les queda el horario, para asignarlos con un clic.
- **Cursos y actividades académicas:**
  - cursos, seminarios, congresos, talleres, diplomados y conferencias;
  - ponentes de la facultad o externos;
  - inscritos (alumnos, docentes o externos nuevos) con control de cupo, asistencia, calificación y estado de pago;
  - materiales adjuntos;
  - constancias imprimibles con folio (`C-AAAA-00001`), solo para acreditados que cumplen la asistencia mínima.

### Clínicas
- **Clínicas y espacios:** clínicas, aulas, laboratorios y consultorios.
- **Operación de clínicas:**
  - áreas y supervisores;
  - equipos, con su estado y fechas de mantenimiento;
  - horario de atención de los consultorios;
  - sesiones clínicas con lista de asistencia (se valida que no choquen consultorio, supervisor y clases, y que el consultorio esté disponible);
  - incidencias con seguimiento, resolución y evidencias.

### Atención clínica
- **Pacientes:**
  - expediente con folio consecutivo (`P-000001`); si la CURP ya está registrada (p. ej. un alumno), se liga a esa persona;
  - contactos de emergencia, antecedentes por tipo, alergias (con aviso visible en el expediente y en el plan de tratamiento) y medicamentos;
  - consultas con motivo, padecimiento actual, síntomas bucales (dolor, sensibilidad, encías y tejidos, otros), intensidad del dolor 0–10, signos vitales y exploración, y notas de evolución;
  - documentos clínicos adjuntos.
- **Diagnósticos:**
  - catálogo con códigos CIE-10 de padecimientos bucales;
  - diagnóstico presuntivo o definitivo, por diente y caras;
  - odontograma interactivo (dientes permanentes y temporales) con historial por diente.
- **Revisión docente:**
  - el docente autoriza, pide correcciones o rechaza diagnósticos, planes de tratamiento y procedimientos realizados;
  - página de "Revisiones pendientes" para cada docente;
  - cualquier cambio al registro hace que vuelva a requerir revisión.
- **Tratamientos:**
  - catálogo de procedimientos con costo sugerido;
  - planes por etapas, con procedimientos ligados al diagnóstico que atienden;
  - un procedimiento realizado queda pendiente de validación docente;
  - materiales usados: si se toman del inventario, se descuentan de la existencia.

### Agenda
- **Citas:**
  - vista semanal y lista con filtros;
  - confirmar, marcar como atendida, registrar inasistencia, cancelar con motivo y reprogramar (la cita original queda ligada a la nueva);
  - valida choques de consultorio, alumno y paciente, el horario de atención del consultorio y las clases programadas;
  - recordatorio por correo: manual desde la cita o automático con `appointments:send-reminders` (programado diario a las 09:00).

### Inventario
- **Artículos:** existencia por almacén y por lote con caducidad; las salidas usan primero lo que caduca antes y no se permite existencia negativa.
- **Movimientos:** entradas, salidas, ajustes, traspasos entre almacenes y consumo clínico, todos registrados en el kárdex.
- **Inventario físico:** se abre un conteo y, al cerrarlo, las existencias se ajustan a lo contado.
- **Catálogos y alertas:** almacenes (general y por clínica) y proveedores; alertas de artículos bajo el mínimo, lotes por caducar y lotes caducados.

### Finanzas
- **Conceptos y adeudos:**
  - conceptos y cuotas;
  - adeudos de alumnos y pacientes, con descuentos o becas autorizados y cancelación;
  - cuotas masivas a los alumnos activos (sin duplicar);
  - cargos al paciente por los procedimientos realizados.
- **Cobro:**
  - estado de cuenta por alumno o paciente;
  - pagos con folio (`R-000001`) aplicados a uno o varios adeudos;
  - recibo imprimible;
  - cancelación de pagos, que conservan su folio.
- **Gastos:** con comprobante adjunto.
- **Cajas y cortes:** apertura con fondo; el efectivo exige caja abierta. El corte muestra lo esperado contra lo contado. Un corte cerrado ya no se modifica.

### Historial de cambios
- Registra quién creó, modificó, eliminó o restauró un registro, cuándo, desde qué IP y qué campos cambiaron (antes y después). Usa tabla y *trait* propios (`LogsActivity`), sin `spatie/laravel-activitylog`.
- Se aplica a usuarios, personas, inscripciones, docentes, clínicas, incidencias, sesiones clínicas, pacientes, diagnósticos, planes y procedimientos, citas, artículos y conteos de inventario, adeudos, pagos, gastos, turnos de caja y actividades académicas.
- No guarda contraseñas, tokens, campos ocultos ni el último acceso.
- Pantalla en Configuración → Historial de cambios (permiso `activity-log.view`), con filtros por tipo de registro, acción, usuario y fechas, y el historial completo de un registro.

### Reportes
- Menú Reportes → catálogo por sección. Cada reporte tiene filtros, indicadores, vista previa paginada con totales y descarga en **PDF** (dompdf, con encabezado institucional y número de página) y **Excel como CSV** (UTF-8 con BOM; los números van sin formato para que Excel los sume).
- 13 reportes: alumnos, participantes de actividades, pacientes, procedimientos realizados, procedimientos por alumno (productividad), sesiones clínicas, incidencias, citas, existencias, movimientos de inventario, pagos, adeudos y gastos.
- Permiso `reports.view` para el menú, y además cada reporte exige el permiso de consulta de su módulo (p. ej. `payments.view`).
- Periodo con atajos (hoy, semana, mes, mes pasado, año, todo). Por omisión se usa el mes en curso en los reportes de movimientos.
- El PDF llega hasta 2,000 renglones y avisa si hay más; el CSV no tiene límite.
- Para agregar un reporte: crear una clase en `app/Reports/Definitions` y registrarla en `App\Reports\ReportRegistry`.
- Las etiquetas de estados viven en `resources/js/lib/labels.json`, que comparten el frontend y PHP (`App\Support\Labels`).

### Rol activo y permisos
- El rol elegido en el selector restringe también las rutas, no solo el menú. Los permisos heredados se toman solo del rol activo y SuperAdmin aplica solo cuando es el rol activo. Los permisos asignados directo al usuario siguen aplicando.
- Se corrigió un error en las rutas `Route::resource`: `->middleware([...])` exigía los cuatro permisos (ver, crear, editar, eliminar) en todas las acciones. Por ejemplo, un alumno no podía abrir la lista de pacientes por no tener `patients.delete`. Ahora se usa `->permissions([...])`, un *macro* que aplica un permiso por acción.
- Los adjuntos validan el permiso del módulo del registro: ver para descargar, crear o editar para adjuntar, editar o eliminar para borrar.

### Inscripción, calificaciones y actas (4 de diciembre de 2026)
- **Periodos:** tienen una ventana de inscripción (`enrollment_starts_at` y `enrollment_ends_at`) en la que los alumnos eligen su grupo.
- **Selección de grupo (alumno):** en Académico → Inscripción y calificaciones. Solo dentro de la ventana, en grupos de su generación y con cupo. Si dos alumnos piden el último lugar a la vez, solo uno lo obtiene. Puede cambiarse de grupo mientras no tenga asistencias ni calificaciones. Un alumno **irregular** no elige grupo: su carga la arma Control Escolar.
- **Cupo:** ahora también se valida al asignar alumnos a mano al grupo.
- **Carga académica** (`course_enrollments`, `App\Support\AcademicLoad`): se genera sola al entrar al grupo y al agregar una materia al grupo. Control Escolar agrega materias de otro grupo como "recursamiento" o da de baja una materia desde el expediente del alumno. Si la materia ya tiene asistencias o calificaciones, queda como baja en vez de borrarse. Una materia con calificaciones no se puede quitar del grupo.
- **Regular o irregular:** se calcula, no se guarda. Es irregular quien reprobó una materia y todavía no la aprueba. Hay filtro en la lista de alumnos.
- **Portal del docente:** Mis materias (`admin/my-classes`) y la vista de cada materia (`admin/courses/{id}`) con estas pestañas:
  - calificaciones, con captura de 0 a 10 y promedios por parcial, teórica, clínica, promedio y final;
  - asistencia: presente, retardo, falta o justificada, una lista por día, con el porcentaje por alumno;
  - criterios y evaluaciones: porcentajes configurables por materia que deben sumar 100 %, modalidad teórica o clínica y número de parciales. Hay botón para cargar los criterios sugeridos del ejemplo;
  - acta.
- **Cálculo** (`App\Support\GradeCalculator`): el promedio de un criterio es la media de sus evaluaciones. El parcial y la final son promedios ponderados.
- **Flujo del acta** (`App\Support\GradeWorkflow`):
  - el docente envía; Control Escolar autoriza o devuelve con motivo;
  - al autorizar se asigna folio `A-AAAA-00001`, se guarda la calificación final con aprobado o reprobado en la carga del alumno y el acta queda bloqueada;
  - para corregir, el docente solicita la corrección con su motivo y Control Escolar reabre el acta o rechaza la solicitud;
  - cada paso queda en `grade_report_events` con usuario, fecha, comentario y una copia de las calificaciones;
  - el acta se imprime en PDF; mientras no está autorizada sale como borrador.
- **Auditoría:** cada calificación guarda `captured_by` y `updated_by`. Además, calificaciones, criterios, evaluaciones, carga y actas quedan en el Historial de cambios con alumno, materia, grupo y periodo.
- **Control Escolar:** rol nuevo `control_escolar`, sincronizado por el seeder. Tiene alumnos, docentes, materias, planes, periodos, grupos y horarios; la pantalla **Actas y calificaciones**, con conteo por estado; autorización; carga académica; e historial académico (kárdex) en el expediente del alumno, con PDF. El alumno consulta y descarga su propio historial.
- **Parámetros nuevos** (grupo "calificaciones"):
  - `grades.passing`: calificación mínima aprobatoria; 6 por omisión;
  - `grades.round_final`: redondear la final a entero; sí por omisión;
  - `grades.min_attendance`: 80 %, solo como aviso; no se impide la calificación.
- **Permisos nuevos:** `my-enrollment.view` (alumno), `my-classes.view` y `grades.capture` (docente), `grades.view`, `grades.authorize`, `academic-load.edit` y `academic-history.view`. Solo captura el docente asignado a la materia (`App\Support\GradeAccess`).
- Pruebas en `tests/Feature/Admin/GradesTest.php` (13).
- [ ] **Confirmar con Control Escolar:** la calificación mínima (6), si la final se redondea a entero, la asistencia mínima, y si la asistencia debe impedir el derecho a calificación (hoy solo avisa).
- [ ] **En el servidor:** correr `migrate`, `RolesAndPermissionsSeeder`, `MenuSeeder` e `InstitutionSeeder` (este último crea los parámetros nuevos). Asignar el rol `control_escolar`.
- [ ] Revisar en el navegador la captura de calificaciones y el acta en PDF.

### Inscripción en línea y restricciones de los docentes (4 de diciembre de 2026)
Sustituye al formulario de Google de inscripción ("un formulario por grupo").
- **Calendario de inscripciones** (Académico → Inscripciones, Control Escolar):
  - el mejor promedio elige grupo primero (`App\Support\EnrollmentCalendar`);
  - promedio general = todas las finales autorizadas; los alumnos sin calificaciones van al final, por matrícula;
  - se reparten en turnos de N alumnos cada X minutos (20 por omisión), entre la hora de inicio y la de fin de cada día, saltando fines de semana;
  - Control Escolar puede mover la hora de un alumno o capturar su promedio a mano (útil mientras el historial no esté en el sistema) y volver a generar.
  - Si el periodo no tiene turnos, rigen las fechas de inscripción del periodo.
- **Inscripción del alumno:**
  - solo en su turno; **única**: no se cambia de grupo ni se repite;
  - el irregular también se inscribe;
  - contesta las preguntas del formulario: adeuda materias, adelantó o regularizó en intersemestral. Vienen prellenadas con su historial (materias que adeuda y cuántas veces las ha cursado);
  - después sube el recibo de la cuota interna y la carta de aceptación de horario firmada. El sistema genera la carta ya llenada con su grupo y horario;
  - si es su **tercera oportunidad** (lo marca él, o el sistema ve 2 reprobadas sin aprobar), también sube la carta compromiso con identificaciones;
  - con todo completo pasa a "en revisión"; Control Escolar valida o regresa con observaciones, y el alumno vuelve a subir.
- **Periodos intersemestrales:** los periodos tienen tipo (ordinario o intersemestral) y la carga tiene los tipos "adelanto" y "regularización".
- **Restricciones de horario:** las aprueba **Secretaría Académica** (rol nuevo `secretaria_academica`). Desde el 10 de diciembre van por semestre (ver abajo).
- **Condiciones de evaluación:** el docente pone condiciones a su materia: asistencia mínima, mínimo en un criterio o mínimo en la parte teórica o clínica. Quien no cumple queda **SD (sin derecho)**: sin calificación, cuenta como reprobada y así aparece en el acta y en el kárdex. Las condiciones se bloquean junto con el acta.
- Pruebas: 5 nuevas en `GradesTest` (18 en total).
- [ ] **Confirmar con Control Escolar:**
  - ¿el promedio para el turno incluye las reprobadas? (hoy sí);
  - ¿después de su turno el alumno ya no puede inscribirse en línea? (hoy no: acude a Control Escolar);
  - el texto de la carta de aceptación (dice "Durango, Dgo.").
- [ ] **En el servidor:** `php artisan migrate`, `php artisan db:seed --class=BaseSeeder` (NO `db:seed` a secas en un servidor que no sea de producción: también carga la demostración) y asignar los roles `control_escolar` y `secretaria_academica`.

### Restricciones por semestre y criterios aprobados por Secretaría Académica (10 de diciembre de 2026)
Mismo flujo para las dos cosas (`App\Support\ApprovalWorkflow`, trait `RequiresApproval`, historial en `approval_events`):
**en captura → enviada → aprobada** (o devuelta a captura con motivo). **Aprobado queda bloqueado**: el docente ya no lo modifica; si se equivocó, pulsa **"Reportar un error"** con su motivo y Secretaría Académica lo **reabre** (vuelve a captura, el docente corrige y lo envía otra vez) o **rechaza el reporte** (sigue aprobado). Secretaría también puede reabrir algo aprobado por su cuenta.

- **Restricciones de horario por semestre** (`schedule_restriction_sets`, uno por docente y periodo):
  - en "Mis restricciones de horario" el docente elige el semestre (por omisión el próximo), agrega sus horarios con motivo (no se enciman) y los envía. Solo se aceptan semestres que no han terminado;
  - botón **"Copiar del semestre anterior"** (copia el último juego aprobado);
  - solo los horarios de un juego **aprobado** (o con error reportado, mientras se decide) limitan la programación de clases. Al reabrirse dejan de aplicar hasta que se aprueben de nuevo;
  - Secretaría Académica revisa en Académico → Restricciones de horario, con filtro por estado y semestre;
  - en el expediente del docente se ven, pero administración ya no puede editarlas ni borrarlas (sí las que registra ella misma).
- **Criterios de evaluación por materia** (`evaluation_plans`, uno por materia): criterios y porcentajes, número de parciales y condiciones (SD).
  - el docente los captura en la pestaña "Criterios y evaluaciones" y los envía (deben sumar 100 %);
  - **las evaluaciones y calificaciones se capturan después de la primera aprobación**; el **acta solo se envía con los criterios aprobados** (si se reabrieron, hay que aprobarlos otra vez);
  - Secretaría Académica revisa en Académico → **Criterios de evaluación** (permiso nuevo `evaluation-plans.review`) o desde la propia materia. Control Escolar no los aprueba.
- **Datos que ya existían:** la migración agrupa las restricciones que los docentes ya habían pedido en su juego del semestre, y **da por aprobados los criterios de las materias que ya los tenían**, para no detener la captura en curso.
- Demo: criterios aprobados en las materias con calificaciones, uno con error reportado; en el periodo siguiente, criterios enviados, devueltos y en captura; restricciones del periodo siguiente en todos los estados.
- Pruebas: `GradesTest` (20; 2 nuevas y la de restricciones reescrita).
- [ ] **Confirmar con Secretaría Académica:** ¿una fecha límite para cargar restricciones al inicio del semestre? (hoy se aceptan mientras el semestre no termine) y ¿los criterios ya existentes se dan por aprobados? (así lo hace la migración).
- [ ] **En el servidor:** `php artisan migrate`, `RolesAndPermissionsSeeder` y `MenuSeeder`.
- [ ] **Fecha límite para los criterios** ("antes de empezar el curso"): hoy no se exige; definir con Secretaría Académica si habrá plazo y qué pasa si no se cumple.
- [ ] Revisar en el navegador "Mis restricciones de horario", "Restricciones de horario", "Criterios de evaluación" y la pestaña de criterios de la materia.

### Avisos de lo pendiente y nada que dé 403 (10 de diciembre de 2026)
- **Mis materias:** cada materia muestra el estado de sus criterios (sin enviar, en revisión, por corregir, aprobados, error reportado) y arriba un aviso: "Tienes N materias sin criterios aprobados: no podrás calificar…", por periodo (vigente y próximos), con enlace a cada uno.
- **Panel:** el docente ve "Materias sin criterios aprobados"; Secretaría Académica ve "Restricciones por aprobar", "Criterios por aprobar" y "Errores reportados por docentes".
- **Criterios de evaluación** (Secretaría) muestra por omisión el periodo vigente y los próximos.
- **Nada que lleve a un 403, en todos los roles:**
  - `php artisan routes:permissions` genera `resources/js/lib/route-permissions.json` (cada ruta del panel con su permiso). `canVisit(url)` en `lib/permissions.ts` lo consulta. **Al agregar o cambiar rutas hay que volver a correrlo**; la prueba `RoutePermissionsTest` falla si quedó desactualizado.
  - Con eso se ocultan solos: el botón del encabezado (`PageHeader`), Ver/Editar/Eliminar de las tablas (`TableActions`; el módulo se toma de la URL si no se indica), los botones de PDF (`PrintLink`) y las migas de pan.
  - Los enlaces de las páginas usan `AdminLink`: sin permiso, un nombre (paciente, clínica, grupo…) queda como texto y un botón ("Agendar cita", "Estado de cuenta", "Editar"…) desaparece (`hide-when-denied`).
  - Los botones dentro de cada página (pasar lista, cobrar, descuentos, caja, movimientos de inventario, catálogos, usuarios, permanencia, configuración, horarios de espacios, registros de clínicas y pacientes…) se revisaron uno por uno con `can()`.
  - Las reglas que no dependen solo del permiso (p. ej. "solo el docente de la materia") siguen resolviéndose con props como `canCapture`.
- **Mi horario y carga** (docente, menú Académico): su horario de la semana del periodo elegido y su carga horaria: horas por semana (total y por materia), horas por día con entrada y salida, materias, grupos, alumnos distintos, horas de supervisión clínica del periodo y sus horarios disponibles aprobados. Imprime el horario en PDF. En el Panel tiene "Mis horas de clase por semana". Las horas se calculan de los horarios programados, no de las horas del plan de estudios (esas se muestran como referencia).
- **El docente ya no tiene el módulo Alumnos** (se quitó `students.view` del rol): no ve el menú ni el contador de alumnos de toda la facultad; ve a sus alumnos en sus grupos y en sus materias. En el servidor hay que correr `php artisan db:seed --class=RolesAndPermissionsSeeder` y `php artisan permission:cache-reset`.
- [ ] Definir con Secretaría Académica si la carga debe compararse con un tope de horas por tipo de nombramiento (tiempo completo, medio tiempo, asignatura); hoy no existe ese dato.
- [ ] Revisar en el navegador con cada rol (alumno, docente, supervisor clínico, Control Escolar, Secretaría Académica, administrativo) que no quede ningún botón que lleve a "No autorizado".

### Periodos de captura de calificaciones (11 de diciembre de 2026)
Control Escolar activa y cierra la captura de calificaciones, igual que la inscripción tiene sus fechas.
- **Quién:** Control Escolar activa y cierra los parciales (confirmado por el usuario el 11 de diciembre de 2026).
- **Dónde:** Control Escolar → **Actas y calificaciones**, tarjeta "Periodos de captura de calificaciones" del periodo elegido en el filtro. Permiso nuevo `grade-capture.manage` (rol `control_escolar` y `admin`).
- **Qué se abre** (`grade_capture_windows`, uno por periodo y parcial):
  - **Parcial N:** el docente guarda solo las calificaciones de ese parcial;
  - **Captura final:** todos los parciales y el **envío del acta**.
- **Cómo:** "Activar" con fecha de inicio y de cierre opcionales. Sin inicio, abre en ese momento; con inicio futuro queda **programada** y abre sola; al pasar la fecha de cierre se **cierra sola**. "Fechas" las cambia y "Cerrar" la cierra en ese momento. Una cerrada se vuelve a activar. Todo queda en el Historial de cambios.
- **Qué se bloquea con la captura cerrada:** guardar o borrar calificaciones, borrar una evaluación con calificaciones o cambiarla de parcial, y enviar el acta (sin captura final). Los criterios, las evaluaciones nuevas y la asistencia **no** dependen de la captura.
- **Excepción:** si Control Escolar **devolvió o reabrió** el acta, el docente la corrige y la reenvía aunque la captura esté cerrada (`App\Support\GradeCapture::isCorrection`).
- **Docente:** en la materia ve un aviso (captura abierta y hasta cuándo, o cerrada); solo los parciales abiertos tienen casillas, y "Enviar a Control Escolar" se desactiva sin captura final.
- **Datos existentes:** la migración deja **abierta la captura final del periodo vigente** para no detener la captura en curso; Control Escolar la cierra cuando corresponda.
- **Demo:** periodo anterior todo cerrado; vigente con parcial 1 cerrado y parcial 2 y final abiertos con fecha de cierre; siguiente con el parcial 1 programado.
- Pruebas: 3 nuevas en `GradesTest` (25 en total).

### Panel y Mi cuenta rediseñados (11 de diciembre de 2026)
Pedido del usuario: más atractivo pero simple y minimalista, para administrativos, docentes y alumnos; le gustan Horarios, Citas, Armar horario y la captura de calificaciones.
- **Panel** (uno solo para todos los roles; cada bloque según permisos): saludo con fecha, rol y periodo; aviso de **captura de calificaciones abierta**; **"Requiere tu atención"** (indicadores de alerta con algo pendiente, p. ej. actas por autorizar y correcciones de acta para Control Escolar); **Resumen**; citas y sesiones de hoy, incidencias y mantenimiento; y **Mis clases de hoy** (docente o alumno) con la clase en curso marcada. Se quitó la guía de "cómo cerrar sesión".
- **Mi cuenta** (`settings/profile`): tarjeta con **foto de perfil** (agregar, cambiar o quitar; es la misma foto de la ficha de la persona y sale también en el menú) y datos principales (rol, matrícula, programa, puesto); datos de la cuenta (nombre y correo); "Tu información en la facultad" (perfiles de alumno, docente o administrativo y datos personales, solo consulta) y roles. Se quitaron el QR, los puntos, la ubicación y los campos que no se guardaban (venían de otro sistema), y "Eliminar cuenta". Colores neutros + rojo FAOD (antes verde).
- Cada persona ve su propia foto aunque no tenga permisos sobre personas.
- [ ] **Laragon local: las subidas de archivos fallan** ("Path must not be empty"): el PHP del servidor web usa `C:\Windows\Temp` como carpeta temporal y no puede resolver rutas ahí (`realpath()` da `false`). Afecta a toda subida (fotos, documentos de inscripción). Solución: en `C:\laragon\bin\php\php-8.5.7-nts-Win32-vs17-x64\php.ini` poner `upload_tmp_dir = "C:/laragon/tmp"` y reiniciar Laragon. En el servidor, revisar que la carpeta temporal de PHP sea accesible.
- Pruebas: `tests/Feature/Settings/ProfilePhotoTest.php` (2).
- Siguiente: las listas (iniciales o foto por persona, filtros más compactos) con el mismo estilo.

### Personas fuera del menú y huecos del sidebar (11 de diciembre de 2026)
- **Personas ya no está en el menú** (pedido del usuario). Se registra desde donde se usa: **"Nuevo alumno"** en Alumnos, **"Nuevo docente"** en Docentes y la entrada nueva **Personal administrativo** (Comunidad, `admin/staff`, permiso `people.view`), que muestra solo al personal administrativo con su botón "Nuevo administrativo". Las pantallas de Personas siguen existiendo.
- Al registrar: un alumno sigue a su **inscripción interna** con el alumno ya elegido; un docente va a su expediente; un administrativo, a Personal administrativo. "Volver" y "Cancelar" regresan a la lista de origen; al editar se vuelve a la ficha de la persona.
- **Sidebar con renglones vacíos (todos los roles salvo SuperAdmin):** `MenuComposer` filtraba los enlaces con `$menu->links = ...`, que no reemplaza la relación: al serializar se mandaba la lista sin filtrar y los enlaces sin permiso llegaban sin URL, como renglones vacíos con su separación. Se corrigió con `setRelation` y el sidebar ignora cualquier enlace sin URL.
- En el servidor: correr `php artisan db:seed --class=MenuSeeder` para quitar Personas y agregar Personal administrativo.
- Pruebas: `tests/Feature/Admin/PeopleMenuTest.php` (4).

### "Ver como" (4 de diciembre de 2026)
- Quien tiene asignado **SuperAdmin** ve en el selector de rol, además de "Mis roles", la sección **"Ver como"** con todos los demás roles del sistema. Al elegir uno navega con el menú, los permisos y los filtros de ese rol, aunque no lo tenga asignado.
- Mientras tanto, el selector se pone en ámbar ("Viendo como …") y el botón "Volver a Super administrador" regresa a su rol. El cambio se guarda en `active_role_id`: sigue al cerrar y abrir sesión hasta que vuelva.
- Con "ver como" alumno o docente se aplican `StudentScope` y `TeacherScope` con la persona del propio SuperAdmin. Si no tiene perfil de alumno o docente, las listas de pacientes, citas, grupos, etc. salen vacías. Sirve para revisar menús y permisos, no para ver los datos de un alumno o docente en particular.
- Código: `User::currentRole()`, `canViewAsAnyRole()`, `canUseRole()` e `isViewingAs()`; props `auth.viewAsRoles` y `auth.viewingAs`; `RoleSwitcher.vue`. Pruebas en `ActiveRoleTest` (2 nuevas).

### Chequeo de permanencia de docentes por WhatsApp (8 de diciembre de 2026)
- Cada mañana (`presence:plan`, 06:00) se toma el horario de clase de cada docente activo en el periodo que contiene la fecha. Las clases seguidas o traslapadas forman un bloque, y se eligen **al azar horas en punto dentro del bloque**: nunca la hora de entrada y siempre con `presence.response_minutes` de margen antes de que el bloque termine, para que alcance a llegar al checador. Ejemplo: clase de 08:00 a 12:00 → 09:00, 10:00 u 11:00.
- **Sin Meta ni API de WhatsApp, sin enlace.** A la hora elegida, en **Académico → Permanencia docente** aparece el botón **Enviar WhatsApp**: abre WhatsApp (web o celular) de quien lo manda con el número del docente y este texto ya escrito: *"Hola {nombre}, por favor acude a checar tu permanencia en el checador escolar más cercano. Gracias. Facultad de Odontología."* (se cambia en `presence.message`). Al pulsarlo el chequeo queda **enviado** (con hora y quién lo mandó); se puede reenviar.
- Secretaría Académica revisa el checador escolar y marca **Checó** o **No checó** (se puede corregir). Un "no checó" se puede **Justificar** con motivo. Estados: programada → enviada → checó / no checó → justificada.
- Permisos `presence-checks.view` y `presence-checks.edit` (enviar, marcar y justificar), asignados a Secretaría Académica.
- Ajustes en **Configuración → Permanencia**: activar la programación, chequeos por docente al día, minutos para llegar al checador, mensaje y lada (52) para teléfonos de 10 dígitos. Se usa `people.phone` del docente; los docentes sin teléfono válido se omiten y el comando los lista.
- Código: `App\Services\PresenceCheckService`, `Admin\PresenceCheckController`. Pruebas en `PresenceCheckTest`.

### Requerimientos completados el 19 de noviembre de 2026
Se compararon contra el documento "Desglose de actividades por módulo" (el número es el del requerimiento) y ya están todos en el código:

- **1.10 Bitácora de accesos:** inicios y cierres de sesión, e intentos fallidos, con IP y dispositivo. Está en Configuración → Historial de cambios → pestaña "Accesos al sistema".
- **2.13 Fotografía del alumno:** se sube desde su expediente y se guarda en el disco privado. El componente `PersonPhoto` se puede reutilizar para docentes y pacientes.
- **4.12 Participación del docente:** actividades que coordinó o en las que fue ponente, clínicas que supervisa, sesiones supervisadas, citas supervisadas y procedimientos validados.
- **5.5, 5.6, 5.13 y 5.15 Actividades:** tipo "jornada académica", objetivos, evaluación interna de 0 a 10 con comentarios, y resultados y observaciones.
- **6.13 Pacientes por alumno o especialidad:** "atendido por" quiere decir que el alumno aparece en una cita, consulta, plan o procedimiento del paciente. La especialidad es la del programa del alumno.
- **7.2 Síntomas en la consulta:** padecimiento actual, síntomas bucales e intensidad del dolor.
- **7.5 y 9.4 Especialidad en el catálogo de diagnósticos y de procedimientos**, con filtro.
- **8.2 Áreas de clínica ligadas a una especialidad.**
- **8.4 Equipo o instrumental** en los equipos de la clínica.
- **8.13 Historial de uso del consultorio:** últimos 90 días de sesiones, citas, actividades e incidencias, en la vista del espacio.
- **9.13 Indicaciones para el paciente** en el plan de tratamiento y en cada procedimiento.
- **10.12, 10.13 y 10.14 Agenda:** vistas de día, semana, mes y lista; botón "Citas de hoy"; filtro por docente supervisor.
- **11.2 y 11.4 Inventario:** tipo de artículo (material, instrumental o equipo) y categorías tomadas del catálogo "Categorías de inventario".
- **11.11 Almacenes de laboratorio:** un almacén se liga a un laboratorio; el material se le asigna con un traspaso.
- **11.12, 11.14, 11.15 y 11.17 Movimientos de inventario:** entrega a un alumno, devolución (puede regresar a su lote original), merma o pérdida, y producto dañado. El kárdex se filtra por alumno.
- **12.4 y 12.9 Cobros sin adeudo, capturados a mano:**
  - en Pagos, el botón "Otro ingreso" sirve para externos, donativos, laboratorio, etc.;
  - en la actividad, el botón "Cobrar" junto a cada participante con pago pendiente;
  - sale recibo con folio, entra al corte de caja y el participante queda como pagado;
  - si el pago se cancela, el participante vuelve a "pendiente".
- **12.6 Trabajos de laboratorio:** categoría "laboratorio" en conceptos de cobro.
- **12.11 Gastos de laboratorio:** un gasto se liga a un laboratorio.
- **12.12 Movimientos de caja:** depósitos y retiros de efectivo en el turno; entran al efectivo esperado del corte. No se permite retirar más de lo que hay.

**Regla de cobro:** nada se cobra en automático. Una persona cobra y lo registra en el sistema.

### Horarios de grupo (21 de noviembre de 2026)
- **Disponibilidad del docente:** si el docente registró su disponibilidad (general o del periodo), cada clase debe caber completa en uno de sus bloques. El error dice qué horario tiene ese día. Si no registró ninguna para el periodo, se le puede programar a cualquier hora.
- **Cambio de docente de una materia que ya tiene horario:** ahora revisa que el nuevo docente no tenga otra clase a esa hora y que esté disponible. Antes no revisaba nada.
- **Horario imprimible en PDF** (carta horizontal, una hoja, con resumen de horas por materia):
  - del grupo, desde su vista;
  - del docente, para el periodo que se elija;
  - del espacio, para el periodo que se elija.

  Botón "Imprimir horario" en cada vista. El código está en `SchedulePrintController`, `App\Support\WeeklyScheduleGrid` y `resources/views/schedules/pdf.blade.php`.
- **Expediente del docente:** el horario de clases tiene selector de periodo (por omisión, el vigente), igual que Espacios. Antes juntaba en una sola semana las clases de todos los periodos.
- **`App\Support\PdfRenderer`:** genera los PDF con dompdf y número de página. Lo usan los reportes y los horarios.
- Pruebas en `tests/Feature/Admin/ClassScheduleTest.php` (14): choques de aula, docente y grupo, periodos distintos, edición, disponibilidad, cambio de docente, periodo en el expediente del docente, los PDF y sus permisos.

### Sitio público (en curso, 19 de noviembre de 2026)
Páginas de varias secciones con información real del sistema (se actualizan solas al registrar datos). Solo muestran información pública: nunca pacientes, alumnos ni participantes.

- **`/` Inicio:** portada, cifras, oferta académica por nivel, próximos cursos y actividades recientes, especialidades, atención clínica (pasos y clínicas), la facultad y contacto.
- **`/oferta-academica`:** programas por nivel (licenciatura, especialidades, maestrías, doctorados y diplomados).
- **`/oferta-academica/{clave}`:** ficha del programa con presentación, objetivos, competencias, perfiles de ingreso y egreso, plan de estudios por periodo (asignaturas, créditos, horas, optativas) y programas relacionados.
- **`/cursos-y-actividades`** (con filtro por tipo) y **`/cursos-y-actividades/{id}`:** ficha con fechas, lugar, cupo disponible, costo, constancia, ponentes y cómo inscribirse. Las canceladas no se muestran.
- **`/atencion-clinica`:** cómo se atiende (pasos), servicios agrupados por especialidad (catálogo de procedimientos, sin costos), clínicas con áreas y consultorios, y qué llevar a la primera cita.
- Layout público compartido (`resources/js/layouts/PublicLayout.vue`) con menú para celular. Los datos de la facultad están en `resources/js/lib/institution.ts`.
- Se agregó el tipo **licenciatura** a los programas académicos.
- Pruebas en `tests/Feature/PublicSiteTest.php`.

## Pendientes

### Sitio público: lo que falta
- [ ] **Revisarlo en el navegador.** Compila y tiene pruebas, pero no se ha visto en pantalla.
- [ ] **Capturar el contenido real** en el sistema: programas (con descripción, duración, objetivos, perfiles y plan de estudios activo), especialidades con descripción, clínicas con ubicación, descripción y áreas, y actividades con descripción. Sin datos, cada sección muestra un mensaje de "próximamente".
- [ ] **Verificar los textos fijos con la facultad:** el mensaje de la portada, los pasos de "¿Cómo me atienden?" y la lista de "¿Qué debo llevar?" (`resources/js/pages/public/Clinical.vue`) son una propuesta y no vienen de una fuente oficial.
- [ ] **Datos de demostración de la FAOD (opcional):** `FaodDemoSeeder` (con los seeders de `database/seeders/Demo/`) reemplaza al antiguo `DemoPublicContentSeeder` y llena todos los módulos. Son reales (públicos, del Plan de Desarrollo FAOD 2019-2025): la oferta académica (Licenciatura de Cirujano Dentista, Maestría en Ciencias Estomatológicas y las especialidades en Periodoncia e Implantología, Ortodoncia y Odontopediatría), el organigrama y el domicilio en Predio Canoas. Son ficticios: las personas (27 docentes, 13 administrativos, 101 alumnos y 48 pacientes), los planes de estudio, los horarios, las clínicas, el inventario, los cobros y las actividades. Las fechas se calculan a partir del día en que se corre. `FaodGradesDemoSeeder` agrega: usuarios de Control Escolar y Secretaría Académica; el periodo anterior con actas autorizadas (historial, promedios y algunos reprobados); el periodo vigente con carga académica, criterios, parciales, asistencia, condiciones (SD) y actas en captura, enviada, autorizada y con corrección solicitada; el periodo siguiente con grupos, turnos de inscripción por promedio (los primeros ya inscritos con solicitudes en todos los estados y documentos PDF de muestra; un turno abierto al momento de sembrar), y restricciones de horario pendientes, aprobada y rechazada. **`DatabaseSeeder` corre todo:** `BaseSeeder` (permisos, roles, menú, catálogos, institución, académico y usuarios) y, fuera de producción, `FaodDemoSeeder`. Cargar todo: `php artisan migrate:fresh --seed`. Solo la base (producción): `php artisan db:seed --class=BaseSeeder`; no se puede borrar por partes, se recarga con `migrate:fresh`. Todos los usuarios demo entran con `12345678` (`@docentes.faod.test`, `@alumnos.faod.test`, `@faod.test`). **No correrlo en producción** (el seeder se niega a correr ahí).
- [ ] **Ideas que quedaron fuera:** horario de atención de cada clínica, galería de fotos de las instalaciones, noticias o avisos, y formulario de contacto o de preinscripción en línea (hoy todo se dirige al correo y al teléfono de la facultad).

### Permisos de alumno y docente (24 de noviembre de 2026)
- **Alumno:** ya no da de alta pacientes ni citas (eso lo hacen recepción y administrativos) ni ve la gestión de grupos. Tiene **Mi horario** (`admin/my-schedule`, con PDF) con sus grupos del periodo. Sigue editando pacientes y citas, y registrando diagnósticos y tratamientos.
- **Docente:** solo consulta, y solo lo suyo (`App\Support\TeacherScope`): los grupos donde da clase, los alumnos de esos grupos, los pacientes que supervisa y las clínicas donde es supervisor. Ve **Mi expediente** (`admin/my-record`) en solo lectura, pero no a los demás docentes. Perdió las citas, las sesiones clínicas, las incidencias, la revisión de diagnósticos y tratamientos, el inventario y todas las altas y ediciones.
- `RolesAndPermissionsSeeder` ahora **sincroniza** los permisos de alumno y docente: si se cambian desde la pantalla de Roles, al volver a correr el seeder regresan a la lista del código.
- Los botones de crear, editar y eliminar se ocultan según los permisos (`auth.permissions` y `resources/js/lib/permissions.ts`). Desde el 10 de diciembre aplica en todos los módulos (ver abajo).

### Alumno: solo lo suyo, y supervisor clínico (27 de noviembre de 2026)
- **`App\Support\StudentScope`** (como `TeacherScope`): con el rol alumno activo se ven solo los pacientes que atiende (aparece en una de sus citas, consultas, diagnósticos, planes o procedimientos) y solo sus propias citas. Con cualquier otro rol activo no se filtra nada.
  - Se aplica en la lista y la búsqueda de pacientes, la agenda (día, semana, mes y lista) y el Panel (citas de hoy y pacientes activos).
  - El middleware `EnsureStudentScope`, en todo el grupo `admin`, responde 404 si una ruta recibe un paciente, una cita o un registro clínico de un paciente ajeno (diagnóstico, odontograma, plan, etapa, procedimiento, material, adjunto). Así quedan cubiertas también las rutas anidadas. Los adjuntos nuevos se revisan en `AttachmentController`.
  - Al editar o reprogramar su cita, el alumno no puede pasársela a otro alumno: se conserva su `student_profile_id`.
  - Un paciente nuevo aparece para el alumno en cuanto recepción le asigna una cita o un plan con ese alumno.
- **Rol `supervisor_clinico`:** revisa y autoriza diagnósticos, planes y procedimientos (`reviews.view` y `reviews.create`). Consulta pacientes, diagnósticos, tratamientos, citas, clínicas y sesiones clínicas, y registra incidencias. No edita expedientes. Ve a todos los pacientes, no solo los suyos. Se asigna desde Usuarios; a un docente que supervisa en clínica se le dan los dos roles. El seeder sincroniza su lista de permisos igual que la de alumno y docente. En los datos demo lo tienen los docentes de clínica.
- Pruebas en `tests/Feature/Admin/StudentScopeTest.php` (8).
- [ ] **Asignar el rol de supervisor clínico** a los docentes que correspondan, en el servidor, después de correr `RolesAndPermissionsSeeder`.

### Falta decidir o hacer
- [ ] **Probar todo en el navegador.** Hay pruebas automáticas de todo, pero las pantallas nuevas no se han revisado a mano. Lo más nuevo es la agenda de día y mes, los cobros "Otro ingreso" y "Cobrar", y las operaciones nuevas de inventario.
- [ ] **Foto de la fachada en alta resolución.** La página de inicio (`/`) y el inicio de sesión ya tienen la identidad de la FAOD/UJED (rojo UJED, logo UJED, datos de la facultad). Por ahora usan la panorámica del campus que publica la UJED (1800×300 px), que en la mitad vertical del inicio de sesión se ve borrosa. Pon una foto vertical de la fachada en `public/images/faod/` y cambia la ruta en `resources/js/lib/institution.ts`. Si la facultad tiene su propio logo, también va ahí.
- [ ] **Usar PHP 8.4 o superior en el PATH.** Con 8.1 fallan `npm run dev` y `npm run build` (Wayfinder). Mientras, usar `C:\laragon\bin\php\php-8.5.7-nts-Win32-vs17-x64\php.exe`.
- [ ] **En el servidor:**
  - correr `php artisan migrate` y los seeders `RolesAndPermissionsSeeder`, `MenuSeeder` y `CatalogSeeder`;
  - configurar el cron de `php artisan schedule:run` (recordatorios de citas);
  - configurar el correo (`MAIL_*`) para los recordatorios y el restablecimiento de contraseñas.
- [ ] **Permanencia: activarla** en Configuración → Permanencia y revisar que los docentes tengan su celular en su ficha. Quien envíe los avisos necesita WhatsApp (web o celular) con el número de la facultad abierto en ese equipo.
- [ ] **Permanencia: decidir con Secretaría Académica** cuántos chequeos al día, cuántos minutos para llegar al checador y si un "no checó" cuenta como falta o solo como aviso.
- [ ] **Grupos y plan de estudios: confirmar con Control Escolar** lo que se tomó por defecto el 10 de diciembre de 2026:
  - quién puede dar una materia se define por **área de conocimiento** (no hay lista de docentes por asignatura);
  - un docente sin el área de la materia **sí se puede asignar**, con aviso en "Revisión del horario";
  - los grupos que ya existían conservan sus materias; con "Cargar materias del plan" se agregan las que falten (incluye optativas);
  - al crear un grupo se cargan solo las **obligatorias**, salvo que se marque "Cargar también las optativas";
  - las horas de teoría y práctica de la asignatura se toman **por semestre** y se reparten entre las semanas del periodo (redondeo a media hora).
- [ ] **Captura de calificaciones: confirmar con Control Escolar** lo que se tomó por defecto el 11 de diciembre de 2026: periodos por parcial más una captura final que abre el envío del acta; las actas devueltas o reabiertas se corrigen fuera del periodo; criterios, evaluaciones y asistencia no dependen de la captura. En el servidor, tras migrar, revisar la captura final que la migración deja abierta en el periodo vigente.
- [ ] **Áreas de conocimiento de las asignaturas reales:** en los datos demo ya están; en producción hay que asignarlas en Asignaturas → Editar ("Quién puede darla") y revisar que los docentes tengan las mismas áreas en su expediente. Sin áreas, "Armar horario" avisa que no se sabe quién puede darla.

### Colores y vistas (27 de noviembre de 2026)
- **Rojo de ujed.mx:** el guinda `#941B2B` se cambió en todo el sistema por el rojo del pie de página de ujed.mx, `#B50000` (oscuro `#910000`, hover `#A30000`), con sus tonos claros. También cambiaron el favicon, el `theme_color` del manifiesto y los colores de los horarios en PDF. Las variables están en `resources/css/app.css` (`--ujed-red*`, `--primary`). Los acentos verdes (`#187744` y familia) se quedaron igual.
- **Fondo del dashboard:** todas las vistas Index, crear y editar usan `#F7F8FA` (antes, crear y editar, Permisos y Ajustes tenían un verde claro).
- **Áreas de conocimiento:** la lista ahora usa `DataTable` y `TableActions` como las demás, con búsqueda y paginación. Crear y editar siguen en el diálogo.
- **TypeScript:** se corrigieron los 20 errores del kit inicial; `vue-tsc --noEmit` ya no marca ninguno. `toUrl()` y `useCurrentUrl()` aceptan enlaces vacíos.

### Limpieza técnica (19 de noviembre de 2026)
- **Restos de Husky eliminados:** componentes, imágenes, el correo de cotizaciones y hojas de estilo sin uso. Los íconos (favicon, ícono de celular), el manifiesto, la imagen para compartir (`public/images/faod/og-faod.jpg`) y `config/seo.php` (sitemap y `llms.txt`) ahora son de la FAOD.
- **`app/Models/people.php` se renombró a `People.php`**, así que la clase ya carga en Linux.
- **Columnas viejas eliminadas:** `teacher_profiles.specialty`, `teacher_profiles.highest_degree` y `staff_profiles.department`. La migración pasa antes sus datos a "Títulos y grados", a las especialidades del docente y a `department_id`. El grado máximo ya no se captura en Personas, sino en el expediente del docente.
- **Folio del paciente:** el consecutivo ahora sale del último folio, no del `id` (con saltos de `id` daba folios no consecutivos).
- **Existencia de inventario** siempre como número, también en MySQL.
- Las 105 pruebas pasan tanto en SQLite como en MySQL.

### Pruebas
- Hay 67 pruebas en `tests/Feature/Admin/`, todas pasando. Cubren cuentas y Panel, rol activo y permisos, clínicas, pacientes, diagnósticos y revisiones, tratamientos, citas, inventario, finanzas, actividades, historial de cambios, reportes y los requerimientos completados (`RequirementsGapTest`).
- Con las del kit inicial, las del sitio público y las de horarios son 156 pruebas, todas pasando (4-dic, en SQLite).
- Para correrlas contra MySQL: crear una base vacía y usar `DB_CONNECTION=mysql DB_DATABASE=<base> php vendor/phpunit/phpunit/phpunit`.
- Se corren con `php -d extension=pdo_sqlite vendor/phpunit/phpunit/phpunit tests/Feature/Admin`. El PHP 8.5 de Laragon no tiene `pdo_sqlite` en php.ini, y `artisan test` no pasa el `-d`.

### Ideas para después
- Historial de mantenimiento de equipos: se descartó por ahora; con las fechas de último y próximo mantenimiento alcanza.

### Folio de pago en la inscripción, CV y subidas en Windows (11 de diciembre de 2026)
- **Inscripción:** el flujo sigue igual (el alumno elige grupo en su turno y sube el recibo con el grupo escrito, la carta de horario y, si aplica, la carta compromiso). La cuota se paga fuera del sistema: al **aprobar**, Control Escolar captura el **folio del ticket o ficha pagada** y la fecha de pago (obligatorios) y el monto (opcional). El folio no se repite dentro del periodo. No se genera ningún cobro.
- **CV:** cada persona carga su currículum (PDF, 10 MB) en Mi cuenta; "Ver CV" en el expediente del docente. Lo ven la persona, y quien tiene `people.view` o `teachers.view`.
- **Subidas en Windows/Laragon:** `App\Support\Uploads` guarda los archivos sin `realpath()` (fallaba con "Path must not be empty"); ya no hace falta tocar `php.ini`.
- [ ] En el servidor: `php artisan migrate` (CV y folio de pago) y `php artisan db:seed --class=RolesAndPermissionsSeeder` (permiso `grade-capture.manage`).
- **Mi cuenta:** solo se cambia la foto (y el CV) y la contraseña; nombre y correo son de solo lectura (se quitó la ruta `PATCH settings/profile`). Decisión del 11 de diciembre de 2026.
- **Intersemestral:** se queda como está: el alumno no lo solicita; Control Escolar le agrega la materia con tipo "Adelanto" o "Regularización". Decisión del 11 de diciembre de 2026.
- [ ] Decidir si se quita la ruta `DELETE settings/profile` (cada usuario puede borrar su propia cuenta con su contraseña; ya no hay botón en pantalla).
- **Comparado con ujed.mx/facultad-de-odontologia (11 dic):**
  - [x] **Especialidad en Endodoncia** (programa EEND, plan de 4 semestres, Clínica de Endodoncia, grupos, docente coordinador y pacientes) en los datos demo. En producción la da de alta Control Escolar. Para verla en local hay que recargar la demo (`migrate:fresh --seed` + `FaodDemoSeeder`).
  - [x] Catálogo de procedimientos: **Puente fijo (por unidad)** PRO-04, **Corona de porcelana** PRO-05 y **Carilla de porcelana** PRO-06 (migración). Costos de referencia: [ ] confirmar con la Facultad.
  - [x] **Brigadas extramuros** (Clínicas → Brigadas extramuros): pláticas, atención o ambas; fecha, lugar, municipio, a quién va dirigida, Unidad Móvil Dental, docente responsable, alumnos participantes, personas en pláticas, pacientes atendidos, servicios realizados y evidencias. Totales de lo realizado. Permisos `brigades.*`: personal administrativo ve, crea y edita; docente consulta; admin todo. Demo: `FaodBrigadeDemoSeeder` (se puede correr sola).
