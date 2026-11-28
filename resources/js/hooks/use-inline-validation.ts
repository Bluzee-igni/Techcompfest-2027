import { useCallback, useState } from 'react';

type ValidatorFn = (
    value: string,
    allValues?: Record<string, string>,
) => string | undefined;

export function useInlineValidation(validators: Record<string, ValidatorFn>) {
    const [touched, setTouched] = useState<Record<string, boolean>>({});
    const [clientErrors, setClientErrors] = useState<
        Record<string, string | undefined>
    >({});

    const runValidation = useCallback(
        (field: string, value: string, allValues?: Record<string, string>) => {
            const validator = validators[field];
            if (!validator) {
                return;
            }
            const message = validator(value, allValues);
            setClientErrors((prev) => {
                if (prev[field] === message) {
                    return prev;
                }
                return { ...prev, [field]: message };
            });
        },
        [validators],
    );

    const handleBlur = useCallback(
        (field: string, value: string, allValues?: Record<string, string>) => {
            setTouched((prev) =>
                prev[field] ? prev : { ...prev, [field]: true },
            );
            runValidation(field, value, allValues);
        },
        [runValidation],
    );

    const handleChange = useCallback(
        (field: string, value: string, allValues?: Record<string, string>) => {
            if (touched[field] || clientErrors[field]) {
                runValidation(field, value, allValues);
            }
        },
        [touched, clientErrors, runValidation],
    );

    const getFieldError = useCallback(
        (field: string, serverError?: string): string | undefined => {
            if (serverError) {
                return serverError;
            }
            return touched[field] ? clientErrors[field] : undefined;
        },
        [touched, clientErrors],
    );

    return {
        handleBlur,
        handleChange,
        getFieldError,
    };
}

export const authValidators = {
    name: (value: string): string | undefined => {
        const trimmed = value.trim();
        if (!trimmed) {
            return 'Nama lengkap wajib diisi.';
        }
        if (trimmed.length < 2) {
            return 'Nama minimal terdiri dari 2 karakter.';
        }
        return undefined;
    },
    email: (value: string): string | undefined => {
        const trimmed = value.trim();
        if (!trimmed) {
            return 'Alamat email wajib diisi.';
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
            return 'Format alamat email belum valid.';
        }
        return undefined;
    },
    password: (value: string): string | undefined => {
        if (!value) {
            return 'Kata sandi wajib diisi.';
        }
        if (value.length < 8) {
            return 'Kata sandi minimal 8 karakter agar akun terlindungi.';
        }
        return undefined;
    },
    passwordLogin: (value: string): string | undefined => {
        if (!value) {
            return 'Kata sandi wajib diisi.';
        }
        return undefined;
    },
    passwordConfirmation: (
        value: string,
        allValues?: Record<string, string>,
    ): string | undefined => {
        if (!value) {
            return 'Konfirmasi kata sandi wajib diisi.';
        }
        if (allValues?.password !== undefined && value !== allValues.password) {
            return 'Konfirmasi kata sandi belum cocok.';
        }
        return undefined;
    },
};
