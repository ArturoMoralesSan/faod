export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginated<T> {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
}

export interface Option {
    id: number;
    name: string;
    code?: string;
}

export interface PersonName {
    id: number;
    first_name: string;
    middle_name?: string | null;
    paternal_surname: string;
    maternal_surname?: string | null;
    phone?: string | null;
    personal_email?: string | null;
}

export interface TeacherOption {
    id: number;
    people_id: number;
    people: PersonName | null;
}

export interface StudentOption {
    id: number;
    people_id: number;
    registration_number: string;
    people: PersonName | null;
}

export interface Attachment {
    id: number;
    title: string;
    original_name: string;
    mime_type: string | null;
    size: number;
    created_at: string;
}

export type Days = Record<number, string>;

export interface ScheduleBlock {
    id: number;
    day_of_week: number;
    start_time: string;
    end_time: string;
    title: string;
    subtitle?: string;
    meta?: string;
    /** Índice para asignar color (p. ej. la materia). */
    colorKey?: number;
}

export interface OdontogramEntryData {
    id: number;
    tooth: string;
    surface: string | null;
    condition: string;
    notes: string | null;
    recorded_at: string;
    patient_diagnosis_id: number | null;
    creator: { name: string } | null;
}

export interface ReviewData {
    id: number;
    decision: string;
    comments: string | null;
    created_at: string;
    reviewer: { name: string } | null;
}

export interface InventoryItemData {
    id: number;
    code: string;
    name: string;
    category: string | null;
    kind: string;
    unit: string;
    minimum_stock: number;
    tracks_expiration: boolean;
    default_supplier_id: number | null;
    description: string | null;
    is_active: boolean;
}

export interface MovementRow {
    id: number;
    type: string;
    quantity: number;
    balance_after: number;
    unit_cost: number | null;
    reason: string | null;
    reference: string | null;
    moved_at: string;
    item?: { id: number; code: string; name: string; unit: string };
    warehouse: { code: string; name: string };
    lot: { lot_number: string | null; expires_at: string | null } | null;
    user: { name: string } | null;
    supplier: { name: string } | null;
    student?: { registration_number: string; people: PersonName | null } | null;
}

/** Alumno o paciente al que se le cobra. */
export interface PayerInfo {
    /** externo: ingreso sin alumno ni paciente (curso, donativo…). */
    type: 'student' | 'patient' | 'externo';
    id: number | null;
    name: string | null;
    code: string;
    url: string | null;
}

export interface ChargeData {
    id: number;
    description: string;
    amount: number;
    discount_amount: number;
    discount_reason: string | null;
    paid_amount: number;
    balance: number;
    due_date: string | null;
    status: string;
    cancellation_reason: string | null;
    concept: { id: number; code: string; name: string } | null;
    academic_period: Option | null;
    payer_info?: PayerInfo | null;
}

/** Resultado de un SearchSelect (búsqueda en el servidor). */
export interface SearchResult {
    id: number;
    label: string;
    hint?: string | null;
    [key: string]: unknown;
}

export interface SelectOption {
    value: string | number;
    label: string;
}

/** Materia del historial académico (App\Support\AcademicHistory). */
export interface HistoryCourse {
    id: number;
    class_section_id: number | null;
    subject_code: string | null;
    subject: string | null;
    credits: number | string | null;
    group: string | null;
    semester: number | null;
    teacher: string | null;
    type: string;
    status: string;
    final_grade: number | null;
    without_right: boolean;
    folio: string | null;
}

export interface AcademicHistoryData {
    periods: {
        id: number | null;
        name: string | null;
        courses: HistoryCourse[];
    }[];
    summary: {
        standing: 'regular' | 'irregular';
        pending_subjects: string[];
        approved: number;
        failed: number;
        in_progress: number;
        credits: number;
        average: number | null;
        graded: number;
    };
}

/** Paso del flujo de aprobación de Secretaría Académica. */
export interface ApprovalEvent {
    id: number;
    action: string;
    comment: string | null;
    created_at: string;
    user: { id: number; name: string } | null;
}

/** Plan de estudios que se puede elegir para un grupo. */
export interface StudyPlanOption {
    id: number;
    academic_program_id: number;
    name: string;
    version: string;
    is_active: boolean;
}

/** Asignatura de un plan en un semestre. */
export interface PlanSubjectRow {
    study_plan_id: number;
    period_number: number;
    is_required: boolean | number;
    id: number;
    code: string;
    name: string;
}

/** Generación con el plan que se propone para sus grupos. */
export interface CohortOption {
    id: number;
    name: string;
    academic_program_id: number;
    academic_program: { id: number; code: string } | null;
    suggested_plan_id: number | null;
}

/** Periodo de captura de calificaciones (App\Models\GradeCaptureWindow). */
export interface CaptureWindow {
    id: number;
    partial: number | null;
    label: string;
    state: 'abierto' | 'programado' | 'cerrado';
    opens_at: string | null;
    closes_at: string | null;
    opened_at: string | null;
    closed_at: string | null;
    opener: { name: string } | null;
    closer: { name: string } | null;
}

/** Periodos de captura de un periodo escolar, para Control Escolar. */
export interface GradeCaptureState {
    period: { id: number; name: string };
    windows: CaptureWindow[];
    partials: number[];
    canManage: boolean;
}
