# Qué puede hacer cada rol en FAOD

Fuente: `database/seeders/RolesAndPermissionsSeeder.php` (11 de diciembre de 2026).
Si cambian los permisos, actualiza este documento.

**Cómo leerlo**
- **Ver**: consultar listados y fichas.
- **Crear / Editar / Eliminar**: dar de alta, modificar o borrar registros.
- Un usuario puede tener **varios roles** y elegir con cuál navegar en el selector de rol. Por ejemplo, alguien puede ser docente y supervisor clínico.
- **Todos los roles** tienen el **Panel** (su contenido depende de los permisos) y **Mi cuenta**: cambiar su **fotografía**, cargar su CV y cambiar su contraseña (Seguridad). El **nombre y el correo no se cambian ahí**: los corrige Control Escolar o administración. Foto y CV requieren que la cuenta esté ligada a una persona registrada.
- **Nada se cobra en automático.** Quien cobra registra el pago a mano. En la inscripción, Control Escolar captura el folio del ticket o ficha pagada.

## Resumen rápido

| Rol | En pocas palabras |
|---|---|
| **SuperAdmin** | Todo, sin restricciones. |
| **admin** | Todos los módulos y la configuración. Es el único que crea programas (licenciatura, especialidades, maestrías…), el catálogo de especialidades, clínicas y el catálogo de procedimientos. |
| **Control Escolar** (`control_escolar`) | Alumnos, docentes, periodos, materias, grupos y horarios, inscripciones, actas, captura de calificaciones y kárdex. |
| **Secretaría Académica** (`secretaria_academica`) | Aprueba restricciones de horario y criterios de evaluación de los docentes; revisa la permanencia de los docentes. |
| **Personal administrativo** (`personal_administrativo`) | Operación diaria: personas, grupos y horarios, clínica, pacientes y citas, inventario, caja y cobros, actividades y brigadas extramuros. |
| **Docente** (`docente`) | Sus materias: asistencia, criterios, calificaciones y actas. También su expediente, sus restricciones de horario y sus grupos y pacientes. |
| **Supervisor clínico** (`supervisor_clinico`) | Revisa y autoriza diagnósticos, tratamientos y procedimientos de los alumnos; registra incidencias clínicas. |
| **Alumno** (`alumno`) | Su horario, su inscripción (elegir grupo, subir documentos), su carga y su kárdex; atiende pacientes en clínica. |

---

## SuperAdmin
- Acceso total a todo el sistema, incluidos los usuarios, roles y permisos. No necesita permisos asignados.
- Puede cambiar a cualquier otro rol para ver el sistema como ese rol.
  - Las pantallas personales ("Mi inscripción", "Mis clases", "Mi expediente") necesitan que su cuenta esté ligada a una persona con ese perfil.

## admin
- Todos los permisos del sistema:
  - usuarios, roles y permisos;
  - personas y configuración general;
  - historial de cambios y reportes;
  - todos los módulos académicos, clínicos y de finanzas.
- Activa y cierra los periodos de captura de calificaciones, igual que Control Escolar.
- **Solo admin** (además de SuperAdmin) puede:
  - crear y editar **programas académicos** de cualquier tipo: licenciatura, especialidad, maestría, doctorado y diplomado;
  - administrar el **catálogo de especialidades** (Endodoncia, Periodoncia, Ortodoncia…);
  - dar de alta **clínicas** y **espacios** (aulas, laboratorios, consultorios);
  - administrar el **catálogo de procedimientos** y sus costos de referencia, y los catálogos de diagnósticos;
  - administrar **conceptos de cobro**, **departamentos** y **catálogos** generales.

## Control Escolar
**Personas**
- Ver, crear y editar personas: alumnos, docentes y personal administrativo.
- Alumnos: ver, crear y editar.
- Docentes: ver y editar su expediente; ver su CV.

**Académico**
- Programas académicos: **solo ver**. No crea programas ni especialidades; eso lo hace admin (ver "Dar de alta una especialidad o maestría").
- Periodos: ver, crear y editar, incluidas las fechas de inscripción.
- Generaciones: ver, crear y editar.
- Materias: ver, crear y editar.
- Planes académicos: ver, crear y editar.
- Grupos y horarios: ver, crear y editar grupos y armar horarios.
- Espacios (aulas y clínicas): ver.

**Inscripciones**
- Generar el calendario de inscripciones por promedio y mover turnos.
- Revisar los documentos del alumno: recibo con el grupo, carta de horario y carta compromiso.
- **Aprobar** la inscripción capturando el **folio del ticket o ficha pagada** y la fecha de pago (el monto es opcional), o regresarla con observaciones.
- Ajustar la carga académica de un alumno: agregar materias de otro grupo (recursamiento) o darlas de baja.
- **Intersemestral:** agregar a la carga del alumno la materia del grupo intersemestral con tipo **"Adelanto"** o **"Regularización"**. El alumno no la solicita en el sistema.

**Calificaciones**
- Ver las calificaciones y actas de cualquier materia.
- **Activar, programar y cerrar los periodos de captura** por parcial y la captura final; reactivar un parcial cerrado.
- Autorizar, devolver y reabrir actas; atender solicitudes de corrección.
- Consultar el historial académico (kárdex) de cualquier alumno.

**Reportes**: ver los reportes de su área.

## Secretaría Académica
- **Aprobar, devolver o reabrir** las restricciones de horario que piden los docentes (por semestre).
- **Aprobar los criterios de evaluación** de cada materia.
- **Chequeo de permanencia** de los docentes: ver y justificar.
- Consultar, sin editar:
  - docentes, grupos, programas, periodos, generaciones, materias, planes y espacios;
  - calificaciones y actas;
  - reportes.

## Personal administrativo
**Personas y académico**
- Personas: ver, crear y editar.
- Alumnos: ver, crear y editar.
- Docentes: ver y editar.
- Grupos y horarios: ver, crear y editar.
- Consultar generaciones, programas, planes académicos y espacios.

**Clínica**
- Clínicas: ver.
- Sesiones clínicas: ver, crear y editar.
- Incidencias clínicas: ver, crear y editar.
- Pacientes: ver, crear y editar.
- Citas: ver, crear, editar y eliminar.

**Inventario y proveedores**: ver, crear y editar.

**Finanzas**
- Conceptos de cobro: ver.
- Cargos: ver, crear y editar.
- Pagos: ver y registrar.
- Gastos: ver, crear y editar.
- Caja: ver cortes, abrir y cerrar caja.

**Actividades académicas**: ver, crear y editar.

**Brigadas extramuros** (Unidad Móvil Dental): ver, crear y editar; registrar resultados y evidencias.

## Docente
Solo ve **lo suyo**: sus grupos, los alumnos de esos grupos, los pacientes que supervisa, sus clínicas y su expediente.
- **Mis clases**:
  - pasar asistencia;
  - definir criterios y condiciones de evaluación;
  - capturar calificaciones (solo en los parciales con captura abierta);
  - enviar el acta (con la captura final abierta);
  - pedir corrección de un acta.
- **Mi expediente**: formación, experiencia, disponibilidad y horario.
- **Restricciones de horario**: solicitarlas. Las aprueba Secretaría Académica.
- Consultar sus grupos, planes académicos, programas, clínicas, pacientes con sus diagnósticos y tratamientos, actividades académicas y brigadas extramuros.

## Supervisor clínico
Se asigna a mano desde Usuarios, normalmente junto con el rol docente.
- **Revisar y autorizar** diagnósticos, planes de tratamiento y procedimientos de los alumnos.
- Ver todos los pacientes, diagnósticos, tratamientos y citas, para abrir cualquier registro que haya que revisar.
- Ver clínicas y sesiones clínicas.
- Incidencias clínicas: ver y registrar.

## Alumno
- **Mi horario**: su horario de clases.
- **Mi inscripción**:
  - elegir grupo en su turno (el mejor promedio elige primero);
  - contestar la declaración: materias que adeuda, adelantadas o regularizadas;
  - subir el recibo con el grupo escrito y la carta de horario, y la carta compromiso si es su tercera oportunidad;
  - consultar su carga académica y su historial académico.
- **Clínica** (bajo supervisión):
  - ver y editar pacientes;
  - registrar diagnósticos y tratamientos;
  - ver y editar citas.
  - No da de alta pacientes ni citas; eso lo hacen recepción y los docentes.

---

## Quién hace qué (procesos clave)

| Proceso | Quién lo hace |
|---|---|
| Crear programas: licenciatura, especialidades, maestrías, doctorados y diplomados | admin |
| Catálogo de especialidades (áreas) | admin |
| Planes de estudio, materias y generaciones de un programa | Control Escolar, admin |
| Registrar alumnos, docentes y personal | Control Escolar, Personal administrativo, admin |
| Armar grupos y horarios | Control Escolar, Personal administrativo, admin |
| Calendario de inscripciones (turnos) | Control Escolar, admin |
| Elegir grupo y subir documentos de inscripción | Alumno |
| Aprobar inscripción (con folio del ticket o ficha pagada) | Control Escolar, admin |
| Materias de intersemestral (adelanto o regularización) | Control Escolar, admin |
| Activar y cerrar periodos de captura de calificaciones | Control Escolar, admin |
| Capturar calificaciones y enviar el acta | Docente |
| Autorizar, devolver o reabrir actas | Control Escolar, admin |
| Aprobar restricciones de horario y criterios de evaluación | Secretaría Académica, admin |
| Autorizar diagnósticos y tratamientos de alumnos | Supervisor clínico, admin |
| Citas y alta de pacientes | Personal administrativo, admin |
| Catálogo de procedimientos y costos | admin |
| Cobros, pagos, gastos y caja | Personal administrativo, admin |
| Brigadas extramuros (Unidad Móvil Dental) | Personal administrativo, admin (docentes consultan) |
| Usuarios, roles, permisos y configuración | admin, SuperAdmin |

---

## Dar de alta una especialidad o maestría

Lo hace **admin**. El mismo camino sirve para licenciatura, doctorado y diplomado.

1. **Académico → Especialidades** (solo si el área no existe): agrega el área, por ejemplo "Endodoncia". Las maestrías de investigación no necesitan área.
2. **Académico → Programas → "Nuevo programa"**:
   - elige el **tipo** (Especialidad o Maestría), el nombre y la clave;
   - en Especialidad, elige el área; en una maestría de investigación déjalo vacío;
   - pon la duración (por ejemplo, 2 años y 4 semestres), la descripción, los objetivos y los perfiles de ingreso y egreso.
3. **Académico → Planes académicos** (Control Escolar o admin): crea su plan de estudios con las materias de cada semestre.
4. **Académico → Generaciones** y **Grupos y horarios** (Control Escolar o admin): crea la generación que ingresa y sus grupos con horario y docentes.
5. Si tiene clínica propia, **Clínicas → Clínicas** (admin): crea la clínica con sus áreas y unidades dentales.
