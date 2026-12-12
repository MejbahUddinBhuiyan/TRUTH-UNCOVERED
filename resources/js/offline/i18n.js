export const messages = {
    en: {
        heading: 'Offline reporting vault',

        intro:
            'Save encrypted reports and evidence on this device.',

        online: 'Network available',
        offline: 'Offline',

        privacy:
            'Use fictional data during development. Local drafts are not submitted reports.',

        passphrase: 'Local vault passphrase',

        passphrase_help:
            'Use a strong, separate passphrase of at least 12 characters. A forgotten passphrase cannot be recovered.',

        confirm: 'Confirm passphrase',

        confirm_help:
            'Required when creating a vault for the first time.',

        unlock: 'Unlock / Set up vault',
        unlock_existing: 'Unlock vault',
        lock: 'Lock vault',

        unlocked: 'Vault unlocked successfully.',
        locked: 'Vault is locked.',

        no_owner:
            'Connect to the internet, sign in and prepare your offline vault from the report creation page first.',

        mismatch:
            'The current account has changed. Sign in again before accessing this vault.',

        no_vault:
            'No local vault exists for this account. Set it up from the online report creation page.',

        confirm_error:
            'The passphrases must match when creating a vault.',

        attachments: 'Offline evidence attachments',

        attachment_help:
            'Images, PDF and supported videos. Maximum 20 files and 32 MiB combined. Selecting files replaces the current attachment set.',

        no_files: 'No attachments selected.',
        clear_files: 'Remove all attachments',

        save: 'Save Offline Draft',

        saved:
            'Encrypted draft saved on this device. Nothing has been submitted to the server.',

        version: 'Local version',

        workspace: 'Open offline workspace',
        online_report: 'Return to online report form',

        existing: 'Open a saved draft',
        select_draft: 'Select a local draft',
        untitled: 'Untitled draft',
        open: 'Open draft',
        new_draft: 'New draft',

        loaded: 'Local draft opened.',
        new_ready: 'New offline draft ready.',

        no_draft: 'Select an existing draft first.',

        dashboard_deleted:
            'The local draft has been deleted.',

        dashboard_delete_refresh:
            'The draft was deleted, but the list could not be refreshed. Lock and unlock the vault to reload it.',

        dashboard_preview_ready:
            'Local evidence is ready to preview.',

        empty:
            'Enter some incident information or attach evidence before saving.',

        unsaved:
            'Discard unsaved changes? Previously saved drafts will remain stored.',

        offline_submit:
            'The server is unavailable. Use Save Offline Draft instead.',

        separate:
            'Offline attachments are not uploaded by the existing online Submit Report button.',

        busy: 'Processing securely…',

        choose: 'Select an option',

        institution_note:
            'Institution names can be entered offline. Directory matching is performed online later.',

        clear_institution: 'Clear linked institution',

        list_error:
            'The draft was saved, but the local draft list could not be refreshed.',

        missing_reference:
            'Offline reference data is unavailable. Reconnect and reload the application.',

        generic:
            'The operation failed. Your previously saved drafts have not been deliberately removed.',

        INVALID_PASSPHRASE:
            'Use a passphrase containing 12–256 characters.',

        UNLOCK_FAILED:
            'Incorrect passphrase or damaged vault data.',

        VERSION_CONFLICT:
            'A newer draft revision exists. Reopen the saved draft before editing again.',

        INVALID_FILE_TYPE:
            'An attachment has an unsupported file type.',

        INVALID_FILE_SIZE:
            'An attachment is empty or exceeds its size limit.',

        ATTACHMENT_LIMIT:
            'The attachment count or combined size limit was exceeded.',

        INVALID_PAYLOAD:
            'Some report fields are invalid or too long.',

        VAULT_LOCKED:
            'Unlock the vault before continuing.',

        QuotaExceededError:
            'Browser storage is full. Free some space safely and try again.',

        UNSUPPORTED_BROWSER:
            'Secure browser storage is unavailable.',

        DATABASE_BLOCKED:
            'Close other application tabs and try again.',

        CONTEXT_FAILED:
            'The server could not verify the current account.',

        STORAGE_UNAVAILABLE:
            'Browser preferences cannot be saved. Check your browser storage settings.',

        CORRUPT_DRAFT:
            'This encrypted draft is damaged and could not be opened.',
    },

    bn: {
        heading: 'অফলাইন রিপোর্টিং ভল্ট',

        intro:
            'এই ডিভাইসে রিপোর্ট ও প্রমাণ এনক্রিপ্ট করে সংরক্ষণ করুন।',

        online: 'নেটওয়ার্ক সংযোগ রয়েছে',
        offline: 'অফলাইন',

        privacy:
            'ডেভেলপমেন্টের সময় কাল্পনিক তথ্য ব্যবহার করুন। স্থানীয় খসড়া জমা দেওয়া রিপোর্ট নয়।',

        passphrase: 'স্থানীয় ভল্টের পাসফ্রেজ',

        passphrase_help:
            'অন্তত ১২টি অক্ষরের একটি শক্তিশালী আলাদা পাসফ্রেজ ব্যবহার করুন। ভুলে গেলে এটি পুনরুদ্ধার করা যাবে না।',

        confirm: 'পাসফ্রেজ নিশ্চিত করুন',

        confirm_help:
            'প্রথমবার ভল্ট তৈরি করার সময় প্রয়োজন।',

        unlock: 'ভল্ট খুলুন / তৈরি করুন',
        unlock_existing: 'ভল্ট খুলুন',
        lock: 'ভল্ট লক করুন',

        unlocked: 'ভল্ট সফলভাবে খোলা হয়েছে।',
        locked: 'ভল্ট লক করা আছে।',

        no_owner:
            'ইন্টারনেটে সংযুক্ত হয়ে লগইন করুন এবং রিপোর্ট তৈরির পৃষ্ঠা থেকে প্রথমে অফলাইন ভল্ট প্রস্তুত করুন।',

        mismatch:
            'বর্তমান অ্যাকাউন্ট পরিবর্তিত হয়েছে। ভল্ট ব্যবহারের আগে আবার লগইন করুন।',

        no_vault:
            'এই অ্যাকাউন্টের স্থানীয় ভল্ট নেই। অনলাইন রিপোর্ট তৈরির পৃষ্ঠা থেকে তৈরি করুন।',

        confirm_error:
            'ভল্ট তৈরির সময় দুটি পাসফ্রেজ একই হতে হবে।',

        attachments: 'অফলাইন প্রমাণ সংযুক্তি',

        attachment_help:
            'ছবি, পিডিএফ এবং সমর্থিত ভিডিও। সর্বোচ্চ ২০টি ফাইল ও মোট ৩২ MiB। নতুন ফাইল নির্বাচন করলে আগের সংযুক্তিগুলো প্রতিস্থাপিত হবে।',

        no_files: 'কোনো সংযুক্তি নির্বাচন করা হয়নি।',
        clear_files: 'সব সংযুক্তি সরান',

        save: 'অফলাইনে খসড়া সংরক্ষণ করুন',

        saved:
            'এনক্রিপ্ট করা খসড়া এই ডিভাইসে সংরক্ষিত হয়েছে। সার্ভারে কিছুই জমা দেওয়া হয়নি।',

        version: 'স্থানীয় সংস্করণ',

        workspace: 'অফলাইন ওয়ার্কস্পেস খুলুন',
        online_report: 'অনলাইন রিপোর্ট ফর্মে ফিরুন',

        existing: 'সংরক্ষিত খসড়া খুলুন',
        select_draft: 'স্থানীয় খসড়া নির্বাচন করুন',
        untitled: 'শিরোনামহীন খসড়া',
        open: 'খসড়া খুলুন',
        new_draft: 'নতুন খসড়া',

        loaded: 'স্থানীয় খসড়া খোলা হয়েছে।',
        new_ready: 'নতুন অফলাইন খসড়া প্রস্তুত।',

        no_draft: 'প্রথমে একটি খসড়া নির্বাচন করুন।',

        dashboard_deleted:
            'স্থানীয় খসড়াটি মুছে ফেলা হয়েছে।',

        dashboard_delete_refresh:
            'খসড়াটি মুছে ফেলা হয়েছে, কিন্তু তালিকা হালনাগাদ করা যায়নি। তালিকা পুনরায় দেখতে ভল্ট লক করে খুলুন।',

        dashboard_preview_ready:
            'স্থানীয় প্রমাণ দেখার জন্য প্রস্তুত।',

        empty:
            'সংরক্ষণের আগে ঘটনার কিছু তথ্য লিখুন অথবা প্রমাণ সংযুক্ত করুন।',

        unsaved:
            'অসংরক্ষিত পরিবর্তন বাতিল করবেন? আগের সংরক্ষিত খসড়া অক্ষত থাকবে।',

        offline_submit:
            'সার্ভারে সংযোগ নেই। অফলাইনে খসড়া সংরক্ষণ করুন।',

        separate:
            'বিদ্যমান অনলাইন রিপোর্ট জমা দেওয়ার বাটন দিয়ে অফলাইন সংযুক্তি আপলোড হয় না।',

        busy: 'নিরাপদভাবে প্রক্রিয়া চলছে…',

        choose: 'একটি অপশন নির্বাচন করুন',

        institution_note:
            'অফলাইনে প্রতিষ্ঠানের নাম লেখা যাবে। পরে অনলাইনে প্রতিষ্ঠানের তথ্য যাচাই করা হবে।',

        clear_institution: 'সংযুক্ত প্রতিষ্ঠান সরান',

        list_error:
            'খসড়া সংরক্ষিত হয়েছে, কিন্তু তালিকা হালনাগাদ করা যায়নি।',

        missing_reference:
            'অফলাইন রেফারেন্স তথ্য পাওয়া যায়নি। সংযোগ ফিরিয়ে পৃষ্ঠা পুনরায় খুলুন।',

        generic:
            'কাজটি সম্পন্ন হয়নি। আগের সংরক্ষিত খসড়া ইচ্ছাকৃতভাবে মুছে ফেলা হয়নি।',

        INVALID_PASSPHRASE:
            '১২–২৫৬ অক্ষরের পাসফ্রেজ ব্যবহার করুন।',

        UNLOCK_FAILED:
            'ভুল পাসফ্রেজ অথবা ক্ষতিগ্রস্ত ভল্ট তথ্য।',

        VERSION_CONFLICT:
            'খসড়ার নতুন সংস্করণ রয়েছে। সম্পাদনার আগে আবার খসড়াটি খুলুন।',

        INVALID_FILE_TYPE:
            'একটি সংযুক্তির ফাইল ধরন সমর্থিত নয়।',

        INVALID_FILE_SIZE:
            'একটি সংযুক্তি খালি অথবা আকারের সীমা অতিক্রম করেছে।',

        ATTACHMENT_LIMIT:
            'সংযুক্তির সংখ্যা অথবা মোট আকারের সীমা অতিক্রম করেছে।',

        INVALID_PAYLOAD:
            'রিপোর্টের কিছু তথ্য ভুল অথবা অতিরিক্ত দীর্ঘ।',

        VAULT_LOCKED:
            'প্রথমে ভল্ট খুলুন।',

        QuotaExceededError:
            'ব্রাউজারের স্টোরেজ পূর্ণ। নিরাপদভাবে কিছু জায়গা খালি করে আবার চেষ্টা করুন।',

        UNSUPPORTED_BROWSER:
            'নিরাপদ ব্রাউজার স্টোরেজ পাওয়া যাচ্ছে না।',

        DATABASE_BLOCKED:
            'অ্যাপের অন্য ট্যাবগুলো বন্ধ করে আবার চেষ্টা করুন।',

        CONTEXT_FAILED:
            'সার্ভার বর্তমান অ্যাকাউন্ট যাচাই করতে পারেনি।',

        STORAGE_UNAVAILABLE:
            'ব্রাউজারের পছন্দ সংরক্ষণ করা যাচ্ছে না। স্টোরেজ সেটিংস পরীক্ষা করুন।',

        CORRUPT_DRAFT:
            'এনক্রিপ্ট করা খসড়াটি ক্ষতিগ্রস্ত হয়েছে এবং খোলা যায়নি।',
    },
};

Object.assign(messages.en, {
    association_done: 'Selected drafts are associated and verified. Guest originals remain. Open a copied draft, then separately authorize synchronization.',
    update_notice: 'An application update is ready. Saved encrypted drafts are retained. Activate it after saving changes, then reload before continuing.',
    update_now: 'Activate update', UPDATE_REQUIRED: 'Application updated. Reload before continuing; saved encrypted drafts remain.',
    VersionError: 'A newer offline storage format is installed. Reload the updated application; do not clear browser data.',
    PASSPHRASE_MISMATCH: 'The passphrase confirmation does not match.', WEAK_PASSPHRASE: 'Use a less repetitive passphrase with at least 12 characters.',
    VAULT_NOT_FOUND: 'This vault is not present. Choose another existing vault or create a new local guest vault.',
    INVALID_SYNC: 'Synchronization metadata could not be verified. Keep the draft and reopen the vault.',
    ACCOUNT_REQUIRED: 'A server-confirmed citizen account is required for this transfer.', INVALID_SELECTION: 'Select one or more saved drafts to associate.',
    privacy: 'Drafts stay encrypted on this device until you authorize synchronization. Clearing browser data, private browsing or storage eviction can remove them. A forgotten passphrase cannot be recovered.',
    no_owner: 'Create a local offline vault, or select an existing vault to unlock. No account is needed for local reporting.',
    vault_choice: 'Choose your local vault', new_guest: 'Create a new local offline vault', guest_vault: 'Local guest vault', account_vault: 'Account vault',
    create_guest: 'Create local offline vault', guest_created: 'Local vault created. Your passphrase is required to reopen it.',
    network_offline: 'Network connection unavailable', server_unreachable: 'Network available; server unreachable', server_reachable: 'Server connected',
    authentication_required: 'Sign in to synchronize; local unlocked work remains on this device.',
    cancel: 'Cancel', discard: 'Discard unsaved changes', delete_title: 'Delete this local draft?',
    delete_notice: 'This removes the selected draft and attachments from this browser only. A synchronized or submitted server report is not deleted.',
    delete_confirm: 'Delete local copy', sync_heading: 'Synchronization and submission',
    sync_notice: 'Local saves, private server drafts and submitted reports are separate. Reconnecting never submits a report.',
    sign_in: 'Sign in online', register: 'Register online', check_session: 'Check connection and account', signed_in_account: 'Citizen account connected.',
    association_heading: 'Associate selected guest drafts',
    association_notice: 'Unlock the guest vault first. Sign in online, then enter the destination account vault passphrase. Existing vaults cannot be overwritten. Selected drafts are copied and verified; the encrypted guest originals remain.',
    selected_drafts: 'Select drafts to associate', destination_passphrase: 'Destination account vault passphrase', destination_confirm: 'Confirm destination passphrase (new vault only)',
    association_consent: 'I authorize associating only these selected drafts with the currently verified citizen account.', associate: 'Associate selected drafts',
    sync_draft: 'Saved draft to synchronize or submit', automatic_sync: 'Allow automatic private-draft synchronization while this vault is unlocked',
    authorize_sync: 'Authorize synchronization', sync_now: 'Sync now', confirm_submit: 'Confirm report submission',
    sync_consent: 'Send this saved draft and its evidence to your verified account as a private server draft? This permission does not submit or publish it. Automatic synchronization uses this permission only while the vault is unlocked.',
    submission_consent: 'Submit this exact saved revision and all synchronized evidence for administrative review? This creates a submitted report and reference. It does not publish an allegation as fact.',
    conflict_heading: 'Both versions preserved', conflict_notice: 'Server data was not overwritten. Review the server draft, or explicitly save a separate local copy for further editing.',
    open_server_report: 'Review private server report', conflict_copy: 'Save a separate local copy',
    conflict_copy_notice: 'Create a new local draft from this local version? The original conflicted draft and server version remain. The copy requires its own synchronization permission.',
    state_local_only: 'Local only', state_pending: 'Pending synchronization', state_synchronizing: 'Synchronizing', state_synchronized: 'Synchronized with evidence',
    state_retry_required: 'Retry required', state_conflict: 'Conflict detected', state_authentication_required: 'Authentication required', state_submission_pending: 'Submission receipt pending; retry explicitly', state_submitted: 'Submitted',
    sync_filter: 'Synchronization status', all_sync_states: 'All synchronization states', malformed_media: 'This media cannot be previewed safely.',
    SAVE_FIRST: 'Save your unsaved changes locally before this action.', SYNC_NOT_AUTHORIZED: 'Authorize synchronization for this selected draft first.',
    AUTH_REQUIRED: 'Sign in as the matching citizen account and unlock the vault again.', NETWORK_ERROR: 'Laravel could not be reached. The draft remains local and can be retried.',
    TIMEOUT: 'The request timed out. Local data is retained; a retry will check existing server receipts.', INVALID_RESPONSE: 'The server response could not be verified. Nothing is marked synchronized.',
    SYNC_FAILED: 'Synchronization was not confirmed. Check the saved fields and connection, then retry. Local data remains.',
    SYNC_CONFLICT: 'A version or evidence conflict was detected. Both versions are retained for review.', SYNC_BUSY: 'Another tab or operation is synchronizing this draft. Try again shortly.',
    INCOMPLETE_SYNC: 'Some evidence has not reached the server. Retry synchronization before submission.', SYNC_FIRST: 'Synchronize this exact saved revision and all evidence before submitting.',
    CONFIRM_SUBMISSION: 'Explicit submission confirmation is required.', DRAFT_NOT_FOUND: 'The selected local draft no longer exists.',
    ASSOCIATION_CONSENT: 'Select drafts and explicitly authorize their association.', CONSENT_REQUIRED: 'Explicit association permission is required.',
    ASSOCIATION_CONFLICT: 'The destination contains a different version, or this guest draft belongs to another association. Both originals remain.',
    ASSOCIATION_FAILED: 'Association could not be verified. The guest source was retained; retry safely.', ACCOUNT_MISMATCH: 'The verified account does not match the destination vault.',
    SUBMITTED_DRAFT: 'This local copy has a submission receipt. Create a separate new draft to report another incident.',
    SYNC_CONFLICT_STORAGE: 'Synchronization metadata changed in another tab. Refresh the saved draft before retrying.',
});

Object.assign(messages.bn, {
    association_done: 'নির্বাচিত খসড়া যুক্ত ও যাচাই হয়েছে। অতিথি মূল কপি আছে। কপি খসড়া খুলে পৃথকভাবে সমন্বয়ের অনুমতি দিন।',
    update_notice: 'অ্যাপের নতুন সংস্করণ প্রস্তুত। সংরক্ষিত এনক্রিপ্ট করা খসড়া থাকবে। পরিবর্তন সংরক্ষণ করে সংস্করণ চালু করুন, তারপর আবার পৃষ্ঠা খুলুন।',
    update_now: 'নতুন সংস্করণ চালু করুন', UPDATE_REQUIRED: 'অ্যাপ হালনাগাদ হয়েছে। চালিয়ে যাওয়ার আগে আবার পৃষ্ঠা খুলুন; সংরক্ষিত এনক্রিপ্ট করা খসড়া আছে।',
    VersionError: 'নতুন অফলাইন স্টোরেজ সংস্করণ আছে। হালনাগাদ অ্যাপ আবার খুলুন; ব্রাউজারের তথ্য মুছবেন না।',
    PASSPHRASE_MISMATCH: 'পাসফ্রেজের নিশ্চিতকরণ মিলছে না।', WEAK_PASSPHRASE: 'অন্তত ১২ অক্ষরের কম পুনরাবৃত্তিমূলক শক্ত পাসফ্রেজ দিন।',
    VAULT_NOT_FOUND: 'এই ভল্ট নেই। অন্য আগের ভল্ট নির্বাচন করুন বা নতুন স্থানীয় অতিথি ভল্ট তৈরি করুন।',
    INVALID_SYNC: 'সমন্বয়ের তথ্য যাচাই হয়নি। খসড়া রেখে ভল্ট আবার খুলুন।',
    ACCOUNT_REQUIRED: 'এই স্থানান্তরে সার্ভারে যাচাইকৃত নাগরিক অ্যাকাউন্ট প্রয়োজন।', INVALID_SELECTION: 'যুক্ত করার জন্য এক বা একাধিক সংরক্ষিত খসড়া নির্বাচন করুন।',
    privacy: 'সমন্বয়ের অনুমতি না দেওয়া পর্যন্ত খসড়া এই ডিভাইসে এনক্রিপ্ট করা থাকে। ব্রাউজারের তথ্য মুছলে, ব্যক্তিগত ব্রাউজিং বা স্টোরেজ সরিয়ে দিলে খসড়া হারাতে পারে। পাসফ্রেজ ভুলে গেলে উদ্ধার করা যায় না।',
    no_owner: 'নতুন স্থানীয় অফলাইন ভল্ট তৈরি করুন অথবা আগের ভল্ট খুলুন। স্থানীয় রিপোর্ট তৈরিতে অ্যাকাউন্ট লাগে না।',
    vault_choice: 'স্থানীয় ভল্ট নির্বাচন করুন', new_guest: 'নতুন স্থানীয় অফলাইন ভল্ট তৈরি করুন', guest_vault: 'স্থানীয় অতিথি ভল্ট', account_vault: 'অ্যাকাউন্টের ভল্ট',
    create_guest: 'স্থানীয় অফলাইন ভল্ট তৈরি করুন', guest_created: 'স্থানীয় ভল্ট তৈরি হয়েছে। আবার খুলতে আপনার পাসফ্রেজ লাগবে।',
    network_offline: 'নেটওয়ার্ক সংযোগ নেই', server_unreachable: 'নেটওয়ার্ক আছে; সার্ভারে পৌঁছানো যাচ্ছে না', server_reachable: 'সার্ভারের সঙ্গে সংযোগ রয়েছে',
    authentication_required: 'সমন্বয়ের জন্য লগইন করুন; খোলা ভল্টের স্থানীয় কাজ এই ডিভাইসেই থাকে।',
    cancel: 'বাতিল', discard: 'অসংরক্ষিত পরিবর্তন বাদ দিন', delete_title: 'স্থানীয় খসড়া মুছবেন?',
    delete_notice: 'শুধু এই ব্রাউজারের নির্বাচিত খসড়া ও সংযুক্তি মুছবে। সমন্বিত বা জমা দেওয়া সার্ভারের রিপোর্ট মুছবে না।',
    delete_confirm: 'স্থানীয় কপি মুছুন', sync_heading: 'সমন্বয় ও রিপোর্ট জমা',
    sync_notice: 'স্থানীয় খসড়া, সার্ভারের ব্যক্তিগত খসড়া এবং জমা দেওয়া রিপোর্ট আলাদা। সংযোগ ফিরলেই রিপোর্ট জমা হয় না।',
    sign_in: 'অনলাইনে লগইন', register: 'অনলাইনে নিবন্ধন', check_session: 'সংযোগ ও অ্যাকাউন্ট যাচাই', signed_in_account: 'নাগরিক অ্যাকাউন্ট সংযুক্ত।',
    association_heading: 'নির্বাচিত অতিথি খসড়া যুক্ত করুন',
    association_notice: 'আগে অতিথি ভল্ট খুলুন। অনলাইনে লগইন করে গন্তব্য অ্যাকাউন্টের ভল্টের পাসফ্রেজ দিন। আগের ভল্ট প্রতিস্থাপিত হবে না। নির্বাচিত খসড়া কপি ও যাচাই হবে; এনক্রিপ্ট করা অতিথি মূল কপি থাকবে।',
    selected_drafts: 'যুক্ত করার খসড়া নির্বাচন', destination_passphrase: 'গন্তব্য অ্যাকাউন্টের ভল্টের পাসফ্রেজ', destination_confirm: 'গন্তব্য পাসফ্রেজ নিশ্চিত করুন (শুধু নতুন ভল্ট)',
    association_consent: 'শুধু নির্বাচিত খসড়াগুলো বর্তমানে যাচাইকৃত নাগরিক অ্যাকাউন্টে যুক্ত করার অনুমতি দিচ্ছি।', associate: 'নির্বাচিত খসড়া যুক্ত করুন',
    sync_draft: 'সমন্বয় বা জমার জন্য সংরক্ষিত খসড়া', automatic_sync: 'ভল্ট খোলা থাকলে ব্যক্তিগত খসড়া স্বয়ংক্রিয় সমন্বয়ের অনুমতি দিন',
    authorize_sync: 'সমন্বয়ের অনুমতি দিন', sync_now: 'এখন সমন্বয় করুন', confirm_submit: 'রিপোর্ট জমা নিশ্চিত করুন',
    sync_consent: 'এই সংরক্ষিত খসড়া ও প্রমাণ আপনার যাচাইকৃত অ্যাকাউন্টে ব্যক্তিগত সার্ভার খসড়া হিসেবে পাঠাবেন? এই অনুমতি রিপোর্ট জমা বা প্রকাশ করে না। ভল্ট খোলা থাকলেই অনুমোদিত স্বয়ংক্রিয় সমন্বয় চলে।',
    submission_consent: 'এই সংরক্ষিত সংস্করণ ও সমন্বিত সব প্রমাণ প্রশাসনিক পর্যালোচনার জন্য জমা দেবেন? জমা দেওয়া রিপোর্ট ও রেফারেন্স তৈরি হবে। অভিযোগকে প্রমাণিত সত্য হিসেবে প্রকাশ করা হবে না।',
    conflict_heading: 'দুই সংস্করণই সংরক্ষিত', conflict_notice: 'সার্ভারের তথ্য প্রতিস্থাপিত হয়নি। সার্ভারের খসড়া দেখুন অথবা সম্পাদনার জন্য স্পষ্টভাবে আলাদা স্থানীয় কপি রাখুন।',
    open_server_report: 'ব্যক্তিগত সার্ভার রিপোর্ট দেখুন', conflict_copy: 'আলাদা স্থানীয় কপি রাখুন',
    conflict_copy_notice: 'এই স্থানীয় সংস্করণ থেকে নতুন খসড়া তৈরি করবেন? মূল দ্বন্দ্বপূর্ণ খসড়া ও সার্ভারের সংস্করণ থাকবে। নতুন কপির জন্য পৃথক সমন্বয়ের অনুমতি লাগবে।',
    state_local_only: 'শুধু স্থানীয়', state_pending: 'সমন্বয়ের অপেক্ষায়', state_synchronizing: 'সমন্বয় হচ্ছে', state_synchronized: 'প্রমাণসহ সমন্বিত',
    state_retry_required: 'আবার চেষ্টা প্রয়োজন', state_conflict: 'সংস্করণের দ্বন্দ্ব', state_authentication_required: 'লগইন প্রয়োজন', state_submission_pending: 'জমার রসিদ অনিশ্চিত; স্পষ্টভাবে আবার চেষ্টা করুন', state_submitted: 'জমা হয়েছে',
    sync_filter: 'সমন্বয়ের অবস্থা', all_sync_states: 'সমন্বয়ের সব অবস্থা', malformed_media: 'এই মিডিয়া নিরাপদে দেখানো যাচ্ছে না।',
    SAVE_FIRST: 'এই পদক্ষেপের আগে অসংরক্ষিত পরিবর্তন স্থানীয়ভাবে সংরক্ষণ করুন।', SYNC_NOT_AUTHORIZED: 'আগে নির্বাচিত খসড়া সমন্বয়ের অনুমতি দিন।',
    AUTH_REQUIRED: 'সংশ্লিষ্ট নাগরিক অ্যাকাউন্টে লগইন করে আবার ভল্ট খুলুন।', NETWORK_ERROR: 'Laravel সার্ভারে পৌঁছানো যায়নি। স্থানীয় খসড়া আছে; আবার চেষ্টা করা যাবে।',
    TIMEOUT: 'অনুরোধের সময় শেষ হয়েছে। স্থানীয় তথ্য আছে; আবার চেষ্টায় সার্ভারের আগের রসিদ যাচাই হবে।', INVALID_RESPONSE: 'সার্ভারের উত্তর যাচাই করা যায়নি। সমন্বিত হিসেবে চিহ্নিত হয়নি।',
    SYNC_FAILED: 'সমন্বয় নিশ্চিত হয়নি। সংরক্ষিত তথ্য ও সংযোগ যাচাই করে আবার চেষ্টা করুন। স্থানীয় তথ্য আছে।',
    SYNC_CONFLICT: 'সংস্করণ বা প্রমাণের দ্বন্দ্ব হয়েছে। পর্যালোচনার জন্য দুই সংস্করণই আছে।', SYNC_BUSY: 'অন্য ট্যাব বা কাজ এই খসড়া সমন্বয় করছে। একটু পরে চেষ্টা করুন।',
    INCOMPLETE_SYNC: 'কিছু প্রমাণ সার্ভারে পৌঁছায়নি। জমার আগে আবার সমন্বয় করুন।', SYNC_FIRST: 'জমার আগে এই সংরক্ষিত সংস্করণ ও সব প্রমাণ সমন্বয় করুন।',
    CONFIRM_SUBMISSION: 'রিপোর্ট জমা দেওয়ার স্পষ্ট নিশ্চিতকরণ প্রয়োজন।', DRAFT_NOT_FOUND: 'নির্বাচিত স্থানীয় খসড়া আর নেই।',
    ASSOCIATION_CONSENT: 'খসড়া নির্বাচন করে যুক্ত করার স্পষ্ট অনুমতি দিন।', CONSENT_REQUIRED: 'যুক্ত করার স্পষ্ট অনুমতি প্রয়োজন।',
    ASSOCIATION_CONFLICT: 'গন্তব্যে অন্য সংস্করণ আছে অথবা অতিথি খসড়া অন্য অ্যাকাউন্টে যুক্ত। দুই মূল কপিই আছে।',
    ASSOCIATION_FAILED: 'যুক্ত করা যাচাই হয়নি। অতিথি মূল কপি আছে; নিরাপদে আবার চেষ্টা করুন।', ACCOUNT_MISMATCH: 'যাচাইকৃত অ্যাকাউন্ট গন্তব্য ভল্টের সঙ্গে মিলছে না।',
    SUBMITTED_DRAFT: 'এই স্থানীয় কপিতে জমার রসিদ আছে। অন্য ঘটনার জন্য আলাদা নতুন খসড়া তৈরি করুন।',
    SYNC_CONFLICT_STORAGE: 'অন্য ট্যাবে সমন্বয়ের তথ্য বদলেছে। আবার চেষ্টার আগে সংরক্ষিত খসড়া খুলুন।',
});

Object.assign(messages.en, {
    sync_complete_notice: 'Your draft and evidence are synchronized. The report has not been submitted.',
    submission_complete_notice: 'Report submitted successfully. Reference:',
    sync_processing: 'Processing your selected draft securely…',
    selection_hint: 'Tick the checkbox beside each draft you want to associate.',
    selection_count: 'Selected drafts',
    automatic_saved: 'Automatic synchronization preference saved.',
    rate_limited: 'Too many requests. Wait briefly before trying again. Your saved draft is safe.',
});
Object.assign(messages.bn, {
    sync_complete_notice: 'খসড়া ও প্রমাণ সার্ভারে সমন্বিত হয়েছে। রিপোর্ট এখনো জমা হয়নি।',
    submission_complete_notice: 'রিপোর্ট সফলভাবে জমা হয়েছে। রেফারেন্স:',
    sync_processing: 'নির্বাচিত খসড়া নিরাপদে প্রক্রিয়া করা হচ্ছে…',
    selection_hint: 'যুক্ত করতে প্রতিটি খসড়ার পাশের চেকবক্স নির্বাচন করুন।',
    selection_count: 'নির্বাচিত খসড়া',
    automatic_saved: 'স্বয়ংক্রিয় সমন্বয়ের পছন্দ সংরক্ষিত হয়েছে।',
    rate_limited: 'অনেক বেশি অনুরোধ করা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন। সংরক্ষিত খসড়া নিরাপদ আছে।',
});

Object.assign(messages.en, { association_partial: 'Some selected drafts could not be associated. Successful copies and all guest originals remain available. Check the drafts before retrying.' });
Object.assign(messages.bn, { association_partial: 'কিছু নির্বাচিত খসড়া যুক্ত করা যায়নি। সফল কপি এবং সব অতিথি মূল খসড়া আছে। আবার চেষ্টা করার আগে খসড়াগুলো যাচাই করুন।' });
