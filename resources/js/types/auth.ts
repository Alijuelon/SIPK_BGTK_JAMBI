export type User = {
    id: number | string;
    name: string;
    email: string;
    avatar?: string;
    leadership_position?: string | null;
    tipe_user?: string | null;
    is_active?: boolean;
    must_change_password?: boolean;
    email_verified_at?: string | null;
    two_factor_enabled?: boolean;
    created_at?: string;
    updated_at?: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    roles?: string[];
    active_role?: string | null;
    panitia_position?: string | null;
    panitia_positions?: string[];
    has_facilitator_assignment?: boolean;
};

export type NotificationItem = {
    id: number;
    activity_id: number | null;
    type: string;
    title: string;
    body: string;
    read_at: string | null;
    created_at: string;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
