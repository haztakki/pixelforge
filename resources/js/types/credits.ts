export type CreditSummary = {
    balance: string;
    held: string;
    available_credit: string;
};

export type LedgerEntry = {
    id: number;
    type: string;
    description: string;
    amount: string;
    is_credit: boolean;
    created_at: string;
};
