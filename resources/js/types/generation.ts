export type GenerationStatus =
    | 'pending'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed'
    | 'rejected';

export type Generation = {
    id: string;
    status: GenerationStatus;
    is_terminal: boolean;
    is_succeeded: boolean;
    can_try_again: boolean;
    waiting_reason: string | null;
    prompt: string;
    size: string;
    quality: string;
    estimate_min: string;
    estimate_max: string;
    charge: string | null;
    image_url: string | null;
    image_expired: boolean;
    error_message: string | null;
    created_at: string;
};

export type Estimate = {
    charge_min: string;
    charge_max: string;
    available_credit: string;
    affordable: boolean;
};

export type GenerationDraft = {
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
};

export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
};

export type Option = {
    value: string;
    label: string;
};
