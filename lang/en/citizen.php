<?php

return [
    'register_page_title' => 'Sign Up | Truth Uncovered',
    'register_eyebrow' => 'JOIN TRUTH UNCOVERED',
    'register_heading' => 'Create your account',
    'register_description' => 'Register to access your private citizen dashboard. Do not submit actual sensitive incidents while this platform is under development.',

    'full_name' => 'Full name',
    'email' => 'Email address',
    'password' => 'Password',
    'confirm_password' => 'Confirm password',
    'password_hint' => 'At least 8 characters, including letters and numbers.',

    'create_account' => 'Create Account',
    'already_registered' => 'Already have an account?',
    'sign_in' => 'Sign in',

    'login_page_title' => 'Login | Truth Uncovered',
    'login_eyebrow' => 'WELCOME BACK',
    'login_heading' => 'Sign in',
    'login_description' => 'Access your Truth Uncovered account securely.',
    'remember_me' => 'Remember me',
    'login_button' => 'Login',
    'no_account' => "Don't have an account?",
    'sign_up' => 'Sign up',

    'account_type_label' => 'Account type',
    'account_types' => [
        'citizen' => 'Citizen',
        'admin' => 'Admin',
        'other' => 'Other',
    ],
    'admin_email_hint' => 'Admin emails must contain @test (e.g., admin@test or sarika@test).',

    'invalid_credentials' => 'The provided email or password is incorrect.',

    'errors' => [
        'name_required' => 'Please enter your full name.',
        'name_max' => 'Your name must not exceed 255 characters.',
        'email_required' => 'Please enter your email address.',
        'email_invalid' => 'Please enter a valid email address.',
        'email_max' => 'Your email address is too long.',
        'email_taken' => 'This email address is already registered.',
        'password_required' => 'Please enter a password.',
        'password_min' => 'Your password must contain at least 8 characters.',
        'password_letters' => 'Your password must contain at least one letter.',
        'password_numbers' => 'Your password must contain at least one number.',
        'password_format' => 'Your password must contain at least one letter and one number.',
        'password_confirmed' => 'The password confirmation does not match.',
        'account_type_invalid' => 'Choose a supported account type (Citizen, Admin, or Other).',
        'admin_email_test' => 'Admin email addresses must include @test (for example: admin@test).',
        'admin_role_mismatch' => 'This account does not have administrator privileges.',
        'use_admin_option' => 'Select the Admin account type option to sign in as an administrator.',
    ],
];
