export type FacilitatorLetter = {
    id: number;
    activity_id: number;
    doc_type: string;
    document_number: string;
    signed_at: string | null;
    sinde_number: string | null;
};

export type FacilitatorDetailMaterial = {
    id: number;
    material_type: string;
    title: string;
    description: string | null;
    size: number;
    created_at: string | null;
};

export type FacilitatorDetailSession = {
    id: number;
    title: string;
    starts_at: string | null;
    ends_at: string | null;
    total_jp: number;
    materials_count: number;
    materials?: FacilitatorDetailMaterial[];
};

export type FacilitatorDetailParticipant = {
    id: string;
    name: string;
    status: string | null;
    attendance_pct: number;
    attendance_status: string | null;
};

export type FacilitatorDetailEvaluation = {
    id: number;
    participant_name: string;
    title: string;
    status: string;
    score: number | null;
    feedback?: string | null;
    submitted_at: string | null;
    graded_at?: string | null;
};

export type FacilitatorDetailScoreRow = {
    user_id: string;
    name: string;
    status: string | null;
    attendance_pct: number;
    pretest: number | null;
    posttest: number | null;
    task_average: number | null;
    final_score: number | null;
};

export type FacilitatorClassDetail = {
    activity: {
        id: number;
        title: string;
        status: string | null;
        starts_at: string | null;
        ends_at: string | null;
        passing_score?: number | null;
        minimum_attendance?: number | null;
    };
    class_info: { id: number; name: string } | null;
    read_only: boolean;
    sessions: FacilitatorDetailSession[];
    participants: FacilitatorDetailParticipant[];
    evaluations: FacilitatorDetailEvaluation[];
    score_rows?: FacilitatorDetailScoreRow[];
    pending_count: number;
    graded_count: number;
    recap_submitted_at: string | null;
};

export type FacilitatorCard = {
    key: string;
    activity_id: number;
    activity_title: string;
    activity_status: string | null;
    class_id: number | null;
    class_name: string;
    total_jp: number;
    session_count: number;
    first_session_id: number;
    participants_count: number;
    materials_count: number;
    graded_count: number;
    pending_count: number;
    progress_pct: number;
    starts_at: string | null;
    ends_at: string | null;
    next_session_at: string | null;
    next_session_title: string | null;
    recap_submitted_at: string | null;
    letters?: FacilitatorLetter[];
};
