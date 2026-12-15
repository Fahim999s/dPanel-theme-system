export const bytesToLabel = (bytes) => {
    let value = Number(bytes || 0);
    let unit = 0;
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    while (value >= 1024 && unit < units.length - 1) { value /= 1024; unit += 1; }
    return `${unit === 0 ? value : value.toFixed(value < 10 ? 2 : 1)} ${units[unit]}`;
};

/** The file name as BackupController's download and restore routes take it. */
export const downloadToken = (filename) => btoa(String(filename))
    .replace(/\+/g, '-')
    .replace(/\//g, '_')
    .replace(/=+$/g, '');
