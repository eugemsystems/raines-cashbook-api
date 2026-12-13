export type User = {
    id: number;
    /** Public identifier (26-char ULID) — the only id that should leave the system in new code. */
    ulid: string;
    name: string;
    email: string;
    phone: string | null;
    job_title: string | null;
    bio: string | null;
    avatar_url: string | null;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    is_super_admin: boolean;
    can_manage_settings: boolean;
    permissions: string[];
    can_view_users: boolean;
    can_moderate_users: boolean;
    can_manage_roles: boolean;
    can_view_dashboard_overview: boolean;
    created_at?: string;
    updated_at?: string;
    [key: string]: unknown;
};

export type Impersonator = {
    id: number;
    name: string;
    email: string;
};

export type Auth = {
    user: User;
    impersonator: Impersonator | null;
    impersonationMode: 'full' | 'read_only' | null;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
