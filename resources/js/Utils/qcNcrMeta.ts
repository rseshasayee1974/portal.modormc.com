/*
Author: ragul-onemodo
Created: 2026-11-30 09:03:27 Asia/Calcutta (UTC+05:30)
*/

// Shared labels for the non-conformance (NCR) pages. Status never relies on colour alone:
// every badge carries an icon and a text label.

export const ncrStatusMeta: Record<string, { label: string; icon: string; cls: string }> = {
    open: { label: 'Open', icon: 'pi pi-exclamation-circle', cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800' },
    investigating: { label: 'Investigating', icon: 'pi pi-search', cls: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/50 dark:text-amber-200 dark:border-amber-800' },
    closed: { label: 'Closed', icon: 'pi pi-check-circle', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800' },
};

export const ncrSeverityMeta: Record<string, { label: string; icon: string; cls: string }> = {
    minor: { label: 'Minor', icon: 'pi pi-info-circle', cls: 'text-slate-600 dark:text-slate-300' },
    major: { label: 'Major', icon: 'pi pi-exclamation-triangle', cls: 'text-amber-700 dark:text-amber-300' },
    critical: { label: 'Critical', icon: 'pi pi-times-circle', cls: 'text-rose-700 dark:text-rose-300' },
};

const sourceLabels: Record<string, string> = {
    test_set: 'Failed cube set',
    specimen_variation: 'Invalid set (retest)',
    conformity_group: 'IS 456 group non-conforming',
    overdue: 'Overdue test',
    manual: 'Raised manually',
};

export const ncrSourceLabel = (source: string): string => sourceLabels[source] ?? source;

export const ncrDecisionLabels: Record<string, string> = {
    accepted: 'Accepted',
    accepted_with_concession: 'Accepted with concession',
    rejected: 'Rejected',
    remove_and_replace: 'Remove and replace',
};
