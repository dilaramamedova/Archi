<?php

/*
 * Pre-launch QA (16.12.2026), area `auth` — front-end copy for the login / register /
 * reset / password-change forms. New keys plus updated values for the new password rule
 * (8+ characters, a letter and a digit, max 72) and the phone hint. Wired in by the main
 * session (TranslationsSeeder / migration upsert).
 */

$r = fn (string $az, string $ru, string $en): array => compact('az', 'ru', 'en');

return [
    'auth' => [
        // resources/js/shared/auth.js failureMessage() — read from #authMsgs in the login modal component.
        'err_expired' => $r(
            'Səhifənin vaxtı bitib. Səhifə yenilənəcək — sonra yenidən cəhd edin.',
            'Время сессии истекло. Страница обновится — затем попробуйте ещё раз.',
            'This page has expired. It will reload — then please try again.'
        ),
        'err_throttle' => $r(
            'Çox sayda cəhd. Bir dəqiqə gözləyib yenidən yoxlayın.',
            'Слишком много попыток. Подождите минуту и попробуйте снова.',
            'Too many attempts. Please wait a minute and try again.'
        ),
        'err_server' => $r(
            'Serverdə xəta baş verdi. Bir az sonra yenidən cəhd edin.',
            'На сервере произошла ошибка. Попробуйте ещё раз чуть позже.',
            'Something went wrong on our side. Please try again in a moment.'
        ),
        // Reset-password checklist row (replaces rule_upper, which the server no longer requires).
        'rule_letter' => $r('Ən azı bir hərf', 'Хотя бы одна буква', 'At least one letter'),
        // Hint under the new-password field on /register and /account.
        'password_hint' => $r(
            'Ən azı 8 simvol, ən azı bir hərf və bir rəqəm.',
            'Минимум 8 символов, хотя бы одна буква и одна цифра.',
            'At least 8 characters, with at least one letter and one digit.'
        ),
        // Updated value (was «at least 8 characters» only).
        'reset_subtitle' => $r(
            'Hesabınız üçün yeni şifrə təyin edin: ən azı 8 simvol, bir hərf və bir rəqəm.',
            'Установите новый пароль для аккаунта: минимум 8 символов, буква и цифра.',
            'Set a new password for your account: at least 8 characters, a letter and a digit.'
        ),
    ],
    'register' => [
        // Updated values (were «Ən azı 6 simvol» and «+994 50 000 00 00»).
        'form.password_placeholder' => $r('Ən azı 8 simvol', 'Минимум 8 символов', 'At least 8 characters'),
        'form.phone_placeholder' => $r('+994 50 123 45 67', '+994 50 123 45 67', '+994 50 123 45 67'),
        'form.phone_hint' => $r(
            'İstənilən formada yazın: +994 50 123 45 67 və ya 050 123 45 67.',
            'В любом формате: +994 50 123 45 67 или 050 123 45 67.',
            'Any format works: +994 50 123 45 67 or 050 123 45 67.'
        ),
    ],
    'business-register' => [
        // Updated value (was «at least 6 characters»).
        'form.password_placeholder' => $r('Ən azı 8 simvol', 'Минимум 8 символов', 'At least 8 characters'),
    ],
    'business-profile-security' => [
        // Updated value (said «a capital letter» — the rule is now a letter and a digit).
        'password.desc' => $r(
            'Ən azı 8 simvol, bir hərf və bir rəqəm.',
            'Минимум 8 символов, одна буква и одна цифра.',
            'At least 8 characters, a letter and a digit.'
        ),
    ],
    'specialist-cabinet-security' => [
        'password.desc' => $r(
            'Ən azı 8 simvol, bir hərf və bir rəqəm.',
            'Минимум 8 символов, одна буква и одна цифра.',
            'At least 8 characters, a letter and a digit.'
        ),
    ],
];
