<?php

return [
    'page_title_index' => 'My Reports | Truth Uncovered',
    'page_title_create' => 'Report an Incident | Truth Uncovered',
    'page_title_edit' => 'Edit Draft Report | Truth Uncovered',
    'page_title_show' => ':title | Report Details | Truth Uncovered',
    'page_title_confirmation' => 'Report Submitted | Truth Uncovered',

    'eyebrow' => 'PRIVATE CITIZEN REPORTING',
    'create_heading' => 'Tell us what happened.',
    'create_intro' => 'Document an incident safely. Save an incomplete draft anytime or submit when all required details are complete. Submitted reports remain private during review.',

    'edit_heading' => 'Edit your saved draft.',
    'edit_intro' => 'Update your incident details, save changes as a draft, or submit when you are ready for review.',

    'index_heading' => 'My Incident Reports',
    'index_intro' => 'Manage your private drafts and follow the review progress of your submitted reports.',

    'stats' => [
        'total' => 'Total reports',
        'drafts' => 'Saved drafts',
        'submitted' => 'Submitted reports',
    ],

    'wizard' => [
        'step_1' => '1. Incident details',
        'step_2' => '2. Where & when',
        'step_3' => '3. Privacy & review',
        'next' => 'Continue',
        'back' => 'Back',
        'step_hint' => 'You can jump between steps or save a draft at any time.',
    ],

    'fields' => [
        'category' => 'Incident category',
        'category_placeholder' => 'Select a category',
        'bribe_amount' => 'Bribe or demanded amount (BDT, optional)',
        'bribe_amount_placeholder' => 'Example: 1250.50',
        'bribe_amount_help' => 'For bribery or extortion only. Enter taka using English digits, with up to two decimal places (maximum 9999999999.99 BDT). Leave blank if unknown. Your individual amount will never be displayed publicly. It may be included in aggregate statistics only after separate authorization and privacy checks.',
        'bribe_amount_offline' => 'When saved offline, this amount stays with your encrypted report. Sign in with the same account to synchronize it.',
        'title' => 'Short report title',
        'title_placeholder' => 'Summarize the incident clearly without exposing personal names',
        'description' => 'Detailed description',
        'description_placeholder' => 'Describe what happened, when it occurred, and relevant facts without sharing sensitive identities.',
        'description_help' => 'Share factual observations (minimum 20 characters required before final submission).',

        'incident_date' => 'Incident date',
        'incident_time' => 'Approximate time (optional)',
        'division' => 'Bangladesh division',
        'division_placeholder' => 'Select a division',
        'district' => 'Bangladesh district',
        'district_placeholder' => 'Select a district',
        'upazila_or_location' => 'Upazila or general area (optional)',
        'upazila_placeholder' => 'Area, upazila, or landmark — avoid private home addresses',
        'institution_id' => 'Tagged institution (optional)',
        'institution_placeholder' => 'Choose a listed institution (optional)',
        'institution_name' => 'Or enter institution name (optional)',
        'institution_name_placeholder' => 'Example: Local Land Office or Service Desk',
        'identity_preference' => 'Identity-display preference',
    ],

    'categories' => [
        'Corruption' => 'Corruption',
        'Bribery' => 'Bribery',
        'Harassment' => 'Harassment',
        'Extortion' => 'Extortion',
        'Hazard' => 'Public Safety Hazard',
        'Land Grabbing' => 'Land-Related Misconduct',
        'Other' => 'Other Public-Interest Incident',
    ],

    'category_descriptions' => [
        'Corruption' => 'Misuse of public power, procurement irregularities, or systemic misconduct.',
        'Bribery' => 'Unauthorized payment or favor demanded for a public or institutional service.',
        'Harassment' => 'Intimidation, coercion, or abusive treatment in public or institutional spaces.',
        'Extortion' => 'Threats or unlawful pressure to extract money, property, or compliance.',
        'Hazard' => 'Unsafe infrastructure, environmental danger, or public safety neglect.',
        'Land Grabbing' => 'Illegal encroachment, disputed land seizure, or falsified land records.',
        'Other' => 'Other public-interest issues that affect community safety or fairness.',
    ],

    'statuses' => [
        'draft' => 'Draft',
        'submitted' => 'Submitted · Under Review',
        'under_review' => 'Under Review',
        'needs_info' => 'Needs More Information',
        'verified' => 'Verified',
        'action_taken' => 'Action Taken',
        'closed' => 'Closed',
        'rejected' => 'Rejected',
    ],

    'identity_modes' => [
        'anonymous' => [
            'title' => 'Anonymous submission (Recommended)',
            'description' => 'Your name and account details are kept strictly separated from review views and are never shown publicly.',
        ],
        'pseudonymous' => [
            'title' => 'Protected alias',
            'description' => 'Reviewers see only a private case reference without your registered name. Never shown publicly.',
        ],
        'verified_citizen' => [
            'title' => 'Verified Citizen attribution',
            'description' => 'The public summary may show the label "Verified Citizen" instead of "Anonymous Citizen". Your name, email and account are never shown. Requires a current Verified Citizen badge.',
        ],
    ],

    'actions' => [
        'new_report' => 'Create New Report',
        'save_draft' => 'Save as Draft',
        'update_draft' => 'Save Draft Changes',
        'submit_report' => 'Submit Report',
        'delete_draft' => 'Delete Draft',
        'delete_confirm' => 'Are you sure you want to delete this draft? This action cannot be undone.',
        'view_details' => 'View Details',
        'edit_draft' => 'Edit Draft',
        'back_to_my_reports' => 'Back to My Reports',
        'apply_filters' => 'Filter Reports',
        'reset_filters' => 'Reset',
    ],

    'filters' => [
        'search_label' => 'Search reports',
        'search_placeholder' => 'Search by title, reference (TU-REP-...), or institution...',
        'status_label' => 'Status',
        'all_statuses' => 'All statuses',
        'category_label' => 'Category',
        'all_categories' => 'All categories',
        'division_label' => 'Division',
        'all_divisions' => 'All divisions',
    ],

    'list' => [
        'not_submitted_ref' => 'Draft (No reference assigned yet)',
        'submitted_on' => 'Submitted',
        'updated_on' => 'Last updated',
        'incident_on' => 'Incident date',
        'empty_heading' => 'No incident reports yet',
        'empty_description' => 'You have not saved any drafts or submitted any reports matching these criteria.',
        'start_first' => 'Start Your First Report',
    ],

    'details' => [
        'reference_code' => 'Reference code',
        'draft_badge' => 'Private Draft',
        'summary_heading' => 'Incident Narrative',
        'metadata_heading' => 'Report Details',
        'location_heading' => 'Location & Institution',
        'privacy_heading' => 'Privacy & Confidentiality',
        'timeline_heading' => 'Status Timeline',
        'no_timeline' => 'No status events recorded yet.',
        'not_specified' => 'Not specified',
        'private_notice' => 'Your report is private. It is accessible only to you and authorized reviewers, and will never appear in the Public Verified Report Directory unless separately reviewed and cleared.',
        'locked_notice' => 'This report has been submitted and is locked from direct editing to preserve verification integrity.',
        'track_case_notice' => 'You can track your case and provide additional information through the Track Case page.',
        'track_case_history' => 'This case is closed or rejected. You can still read its existing history on the Track Case page, but additional information cannot be submitted.',
    ],

    'confirmation' => [
        'eyebrow' => 'SUBMISSION CONFIRMED',
        'heading' => 'Your report has been securely recorded.',
        'lead' => 'Keep your private reference code below to track status updates in your My Reports workspace.',
        'reference_label' => 'Public-facing reference number',
        'status_label' => 'Current status',
        'submitted_at_label' => 'Submitted at',
        'privacy_title' => 'Privacy reminder',
        'privacy_body' => 'Your submission is NOT automatically public. Reporter identities and exact details stay private while awaiting verification.',
        'view_report' => 'View Report Details',
        'my_reports' => 'Go to My Reports',
        'create_another' => 'Submit Another Report',
    ],

    'aside' => [
        'heading' => 'Your safety is part of the design',
        'point_1' => 'Drafts remain completely private to your account.',
        'point_2' => 'Submitting never publishes your report automatically.',
        'point_3' => 'Reporter identity is never exposed in public endpoints.',
        'point_4' => 'Each submitted report receives a unique TU-REP reference code.',
    ],

    'flash' => [
        'draft_saved' => 'Draft saved privately. You can continue editing or submit whenever ready.',
        'draft_updated' => 'Draft changes saved.',
        'submitted' => 'Report submitted successfully and queued for private review.',
        'draft_deleted' => 'Draft deleted.',
    ],

    'history' => [
        'draft_created' => 'Private draft created by citizen.',
        'draft_updated' => 'Draft updated by citizen.',
        'submitted' => 'Report finalized and submitted for initial review.',
    ],

    'errors' => [
        'cannot_edit_submitted' => 'Submitted reports are locked and cannot be edited directly.',
        'cannot_delete_submitted' => 'Submitted reports cannot be deleted to preserve case audit integrity.',
        'already_submitted' => 'This report has already been submitted.',
        'draft_uuid_conflict' => 'A conflicting draft identifier was encountered.',
    ],

    'validation' => [
        'bribe_amount' => 'Enter a BDT amount from 0 to 9999999999.99 using English digits and up to two decimal places, for example 1250.50. Do not use commas, currency symbols or scientific notation.',
        'bribe_amount_category' => 'An amount can only be supplied for a bribery or extortion report.',
        'status_prohibited' => 'Reporters cannot set verification or approval statuses directly.',
        'reference_prohibited' => 'Reference numbers are generated automatically by the system upon submission.',
        'title_required' => 'Please enter a short report title before submitting.',
        'title_min' => 'The report title must be at least 5 characters.',
        'category_required' => 'Please select an incident category.',
        'category_invalid' => 'The selected incident category is invalid.',
        'description_required' => 'Please provide a detailed description of the incident.',
        'description_min' => 'Please write at least 20 characters describing what happened.',
        'incident_date_required' => 'Please provide the incident date.',
        'incident_date_future' => 'The incident date cannot be in the future.',
        'division_required' => 'Please select a Bangladesh division.',
        'division_invalid' => 'The selected division is not a valid Bangladesh division.',
        'district_required' => 'Please select a district within the chosen division.',
        'division_required_with_district' => 'Please select a division before choosing a district.',
        'district_division_mismatch' => 'The selected district does not belong to the chosen division.',
        'identity_required' => 'Please choose an identity-display preference.',
        'draft_empty' => 'Please enter at least a title, category, description, or location before saving a draft.',
    ],
];
