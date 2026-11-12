export function matchesTaskBarcode(task, value) {
    const codes = task.scan_codes ?? (task.zoned ? [task.scan_code] : [task.code, task.barcode, task.receipt_number]);
    return codes.filter(Boolean).includes(value?.trim());
}

export async function explainScanMismatch(value, api, online, fallback) {
    if (!online || !/^R\d{8}$/.test(value?.trim())) return fallback;
    try {
        await api('scan-identity', {barcode: value.trim()});
        return fallback;
    } catch (error) {
        return error.message || fallback;
    }
}
