type ValidatableElement = HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;

const defaultMessage = 'Nilai tidak valid. Periksa kembali isian Anda.';

/**
 * Pesan peringatan validasi bawaan browser dalam bahasa Indonesia.
 */
function messageFor(el: ValidatableElement): string {
    const validity = el.validity;

    if (validity.valueMissing) {
        if (el instanceof HTMLInputElement) {
            if (el.type === 'checkbox') {
                return 'Wajib dicentang untuk melanjutkan.';
            }

            if (el.type === 'radio') {
                return 'Pilih salah satu opsi.';
            }
        }

        if (el instanceof HTMLSelectElement) {
            return 'Wajib dipilih.';
        }

        return 'Wajib diisi.';
    }

    if (validity.typeMismatch) {
        if (el instanceof HTMLInputElement) {
            if (el.type === 'email') {
                return 'Format email tidak valid. Contoh: nama@email.com.';
            }

            if (el.type === 'url') {
                return 'Format tautan tidak valid. Contoh: https://contoh.id.';
            }
        }

        return 'Format isian tidak valid.';
    }

    if (validity.tooShort) {
        const min = el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement ? el.minLength : 0;

        return `Terlalu pendek. Minimal ${min} karakter.`;
    }

    if (validity.tooLong) {
        const max = el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement ? el.maxLength : 0;

        return `Terlalu panjang. Maksimal ${max} karakter.`;
    }

    if (validity.patternMismatch) {
        return 'Format isian tidak sesuai. Periksa kembali penulisannya.';
    }

    if (validity.rangeUnderflow) {
        const min = el instanceof HTMLInputElement ? el.min : '';

        return `Nilai terlalu kecil. Minimal ${min}.`;
    }

    if (validity.rangeOverflow) {
        const max = el instanceof HTMLInputElement ? el.max : '';

        return `Nilai terlalu besar. Maksimal ${max}.`;
    }

    if (validity.stepMismatch) {
        return 'Nilai tidak sesuai kelipatan yang diizinkan.';
    }

    if (validity.badInput) {
        return 'Masukkan angka atau tanggal yang valid.';
    }

    return defaultMessage;
}

/**
 * Ganti pesan validasi bawaan browser (yang mengikuti bahasa browser)
 * dengan pesan bahasa Indonesia untuk seluruh input formulir.
 */
export function initializeNativeValidationMessages(): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.addEventListener(
        'invalid',
        (event) => {
            const target = event.target;

            if (
                !(target instanceof HTMLInputElement) &&
                !(target instanceof HTMLTextAreaElement) &&
                !(target instanceof HTMLSelectElement)
            ) {
                return;
            }

            // Bersihkan pesan lama agar validitas dinilai ulang dengan benar.
            target.setCustomValidity('');
            target.setCustomValidity(messageFor(target));
        },
        true,
    );

    const clearCustomValidity = (event: Event) => {
        const target = event.target;

        if (
            (target instanceof HTMLInputElement ||
                target instanceof HTMLTextAreaElement ||
                target instanceof HTMLSelectElement) &&
            target.validity.customError
        ) {
            target.setCustomValidity('');
        }
    };

    document.addEventListener('input', clearCustomValidity, true);
    document.addEventListener('change', clearCustomValidity, true);
}
