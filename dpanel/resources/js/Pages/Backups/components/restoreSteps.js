// The steps dRust reports for a restore, in order (see RestoreProgress in
// drust/src/api/website.rs). Labels: backups.index.step.*
export const RESTORE_STEPS = ['queued', 'validating', 'inspecting', 'disk_check', 'extracting', 'reading_manifest', 'account', 'files', 'databases', 'permissions', 'finalizing'];

export const restoreStepLabel = (t, key) => (RESTORE_STEPS.includes(key) ? t(`backups.index.step.${key}`) : key || t('backups.index.unknownStep'));
