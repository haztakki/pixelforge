import type { User } from '@/types/auth';

export type ProfitTotals = {
    generation_count: number;
    spend: string;
    provider_cost: string;
    profit: string;
};

export type PixelforgeUsage = {
    generation_count: number;
    cost: string;
    matches: boolean;
};

export type UserProfit = {
    user: User | null;
    totals: ProfitTotals;
};

export type ProfitReportDay = {
    date: string;
    totals: ProfitTotals;
    pixelforge: PixelforgeUsage | null;
    users: UserProfit[];
};

export type ProfitReport = {
    days: ProfitReportDay[];
    totals: ProfitTotals;
    pixelforge: PixelforgeUsage | null;
    usage_error: string | null;
};
