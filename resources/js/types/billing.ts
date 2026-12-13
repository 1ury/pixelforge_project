/** An amount of money as the server sends it: exact nanodollars plus display strings. */
export type Money = {
    nano: number;
    usd: string;
    formatted: string;
};

export type Credits = {
    balance: Money;
    reserved: Money;
    available: Money;
    packs: number[];
};

export type Pricing = {
    rates: Record<TokenType, string>;
    tokens: {
        characters_per_text_token: number;
        text_token_variance: number;
        per_reference_image: number;
        output: Record<string, Record<string, number>>;
        reasoning: Record<string, { min: number; max: number }>;
    };
};

export type TokenType =
    | 'input_text_tokens'
    | 'input_image_tokens'
    | 'output_tokens'
    | 'reasoning_tokens';

export type TokenUsage = Record<TokenType, number>;

export type GenerationStatus =
    | 'submitting'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed';

export type Generation = {
    id: string;
    pixelforge_id: string | null;
    status: GenerationStatus;
    status_detail: string | null;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    estimated_min: Money;
    estimated_max: Money;
    charge: Money | null;
    usage: TokenUsage | null;
    image_url: string | null;
    image_expired: boolean;
    image_url_expires_at: string | null;
    error_code: string | null;
    error_message: string | null;
    created_at: string;
    completed_at: string | null;
};
