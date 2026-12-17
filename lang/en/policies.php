<?php

return [
    'links' => 'Privacy and terms',
    'new_tab' => '(opens in a new tab)',
    'version' => 'Policy version :version',
    'draft' => 'Draft for local development. The project owner and an appropriate legal reviewer must approve this policy before public release.',
    'confirmation_title' => 'Confirm your eligibility',
    'confirmation_required' => 'Confirm that you are at least 18 and accept the current Terms of Use to enter your workspace.',
    'adult_label' => 'I confirm that I am 18 years of age or older.',
    'terms_label' => 'I have read and accept the Terms of Use.',
    'adult_required' => 'Confirm that you are 18 years of age or older.',
    'terms_required' => 'Accept the Terms of Use to continue.',
    'version_changed' => 'Review the current policies, then confirm your age and accept the Terms of Use again.',
    'continue' => 'Confirm and continue',
    'lifecycle_access' => 'You can still use Account Data to export your records or delete your account if you meet the usual account security requirements.',
    'privacy' => [
        'title' => 'Privacy Policy',
        'sections' => [
            [
                'title' => 'Information you provide',
                'paragraphs' => [
                    'ISL MYself uses your name and email to create and manage your account. We record when you confirmed that you are at least 18 and which policy version you accepted. Your date of birth is optional in your profile. Registration does not ask for identity documents.',
                    'Your settings and any fitness profile, goals, measurements, workouts, food entries, nutrition targets and journal entries you add support your personal workspace. Some records may contain sensitive health or lifestyle information. Your preferences control the language, time display, and units used in the app.',
                ],
            ],
            [
                'title' => 'Private records and administration',
                'paragraphs' => [
                    'Personal records are private by default. Administrative permissions let authorized operators manage account status or maintain the shared exercise and food catalogs. These permissions do not give operators general access to your private fitness, nutrition or journal records.',
                    'Progress photos are optional. The app stores a normalized copy and a thumbnail on private storage, along with the date, angle and notes you supply. It removes embedded image metadata during processing. Only the account owner can view or download the stored images.',
                ],
            ],
            [
                'title' => 'Sign-in and sessions',
                'paragraphs' => [
                    'The app stores a password hash, verification and recovery information, and any two-factor or passkey data you set up. Session records may contain your account identifier, IP address, browser information and recent activity time. Session cookies keep you signed in and protect forms. A remember-me cookie is used if you choose that option. The browser stores your appearance preference.',
                ],
            ],
            [
                'title' => 'Nutrition estimates',
                'paragraphs' => [
                    'If you choose the optional nutrition estimator and save a result, the app retains the calculation inputs and result with your nutrition target. It does not store your individual screening answers, and the saved estimate does not contain your date of birth. Estimates are general information and are not individual medical or nutrition advice.',
                ],
            ],
            [
                'title' => 'Export and deletion',
                'paragraphs' => [
                    'An active account with verified email and recent password confirmation can download its data as JSON under Settings → Account Data. Deletion also requires your current password and explicit acknowledgement. Any administrative permissions must be revoked before self-service deletion. These options do not require acceptance of a newer policy version.',
                    'Deletion permanently removes your account and owned records from the live database. Limited administrative audit records can remain, and historical backups may contain a copy until they expire. Other accounts and shared catalog records remain. The request channel for people who cannot use self-service and the retention schedule must be approved before public release.',
                    'The JSON export includes progress photo details. To save an image, download its JPEG individually from Progress Photos. Deleting a photo or account removes live access and queues the private copies for removal, with retries if storage is temporarily unavailable. A restricted ledger keeps the minimum references needed to keep deletions in effect when recovering a backup.',
                ],
            ],
        ],
    ],
    'terms' => [
        'title' => 'Terms of Use',
        'sections' => [
            [
                'title' => 'Who can use the service',
                'paragraphs' => [
                    'You must be at least 18 years old to register and use the workspace. Confirm your age truthfully and accept the current Terms of Use. Existing account holders must confirm before entering the workspace. The Privacy Policy explains how the service uses your information.',
                ],
            ],
            [
                'title' => 'Your account and use of the app',
                'paragraphs' => [
                    'Keep your sign-in credentials private and enter information you have permission to use. Do not attempt to access someone else’s account or private records, disrupt the service, or misuse the shared catalogs. Authorized operators can suspend account access.',
                ],
            ],
            [
                'title' => 'Fitness and nutrition information',
                'paragraphs' => [
                    'ISL MYself helps you record and review fitness, nutrition and well-being information. Estimates are optional and only available when the calculator’s separate eligibility checks pass. They do not diagnose or treat conditions or replace advice from a qualified professional. You can enter nutrition targets manually.',
                ],
            ],
            [
                'title' => 'Your records and account closure',
                'paragraphs' => [
                    'You can export eligible account data or permanently close your account from Settings → Account Data under the existing security requirements. Save a copy first if you want to keep your records. Account closure affects live personal records. Limited audit records and historical backups may remain as described in the Privacy Policy.',
                ],
            ],
        ],
    ],
];
