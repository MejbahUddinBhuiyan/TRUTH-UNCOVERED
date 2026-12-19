export function workspaceMarkup(standalone) {
    return `
        <div
            class="tu-language"
            data-local-language
            ${standalone ? '' : 'hidden'}
        >
            <button type="button" data-lang="en">
                EN
            </button>

            <button type="button" data-lang="bn">
                বাংলা
            </button>
        </div>

        <h2 data-t="heading"></h2>

        <p class="tu-muted" data-t="intro"></p>

        <span
            class="tu-connection"
            data-connection
        ></span>

        <div
            class="tu-notice"
            data-t="privacy"
        ></div>

        <div class="tu-group" data-lock-box>

            <label data-vault-picker ${standalone ? '' : 'hidden'}>
                <span data-t="vault_choice"></span>
                <select data-vault-choice></select>
            </label>

            <label>
                <span data-t="passphrase"></span>

                <input
                    type="password"
                    data-passphrase
                    autocomplete="off"
                    maxlength="256"
                    spellcheck="false"
                >
            </label>

            <p
                class="tu-muted"
                data-t="passphrase_help"
            ></p>

            <div data-confirm-box>

                <label>
                    <span data-t="confirm"></span>

                    <input
                        type="password"
                        data-confirm
                        autocomplete="new-password"
                        maxlength="256"
                        spellcheck="false"
                    >
                </label>

                <p
                    class="tu-muted"
                    data-t="confirm_help"
                ></p>

            </div>

            <button
                type="button"
                data-unlock
                data-t="unlock"
            ></button>

        </div>

        <div data-editor hidden>

            <div data-standalone-editor hidden>

                <hr class="tu-divider">

                <label>
                    <span data-t="existing"></span>

                    <select data-drafts></select>
                </label>

                <div class="tu-actions tu-group">

                    <button
                        type="button"
                        class="tu-secondary"
                        data-open
                        data-t="open"
                    ></button>

                    <button
                        type="button"
                        class="tu-secondary"
                        data-new
                        data-t="new_draft"
                    ></button>

                </div>

                <hr class="tu-divider">

                <form
                    id="tu-offline-report-form"
                    class="tu-group"
                    autocomplete="off"
                >
                    <label>
                        <span data-field="category"></span>
                        <select name="category"></select>
                    </label>

                    <label>
                        <span data-field="title"></span>

                        <input
                            name="title"
                            type="text"
                            maxlength="200"
                        >
                    </label>

                    <label>
                        <span data-field="description"></span>

                        <textarea
                            name="description"
                            maxlength="10000"
                        ></textarea>
                    </label>

                    <div class="tu-grid">

                        <label>
                            <span data-field="incident_date"></span>

                            <input
                                name="incident_date"
                                type="date"
                            >
                        </label>

                        <label>
                            <span data-field="incident_time"></span>

                            <input
                                name="incident_time"
                                type="time"
                            >
                        </label>

                        <label>
                            <span data-field="division"></span>
                            <select name="division"></select>
                        </label>

                        <label>
                            <span data-field="district"></span>
                            <select name="district"></select>
                        </label>

                    </div>

                    <label>
                        <span data-field="upazila_or_location"></span>

                        <input
                            type="text"
                            name="upazila_or_location"
                            maxlength="255"
                        >
                    </label>

                    <label>
                        <span data-field="institution_name"></span>

                        <input
                            type="text"
                            name="institution_name"
                            maxlength="160"
                        >
                    </label>

                    <input
                        type="hidden"
                        name="institution_id"
                    >

                    <p
                        class="tu-muted"
                        data-t="institution_note"
                    ></p>

                    <button
                        type="button"
                        class="tu-secondary"
                        data-clear-institution
                        data-t="clear_institution"
                        hidden
                    ></button>

                    <label>
                        <span data-field="identity_preference"></span>

                        <select
                            name="identity_preference"
                        ></select>
                    </label>

                </form>

            </div>

            <hr class="tu-divider">

            <div class="tu-files">

                <h3 data-t="attachments"></h3>

                <p
                    class="tu-muted"
                    data-t="attachment_help"
                ></p>

                <input
                    type="file"
                    multiple
                    data-files
                    aria-label="Attachments"
                    accept="image/jpeg,image/png,image/webp,application/pdf,video/mp4,video/webm,video/quicktime"
                >

                <p
                    class="tu-file-list"
                    data-file-list
                ></p>

                <button
                    type="button"
                    class="tu-secondary"
                    data-clear-files
                    data-t="clear_files"
                ></button>

            </div>

            <p
                class="tu-muted"
                data-online-notice
                data-t="separate"
                hidden
            ></p>

            <div class="tu-actions tu-group">

                <button
                    type="button"
                    data-save
                    data-t="save"
                ></button>

                <button
                    type="button"
                    class="tu-secondary"
                    data-lock
                    data-t="lock"
                ></button>

            </div>

        </div>

        <div
            class="tu-status"
            data-status
            role="status"
            aria-live="polite"
        ></div>

        <div class="tu-actions tu-group">

            <a
                class="tu-button tu-secondary"
                href="${
                    standalone
                        ? '/reports/create'
                        : '/offline-report.html'
                }"
                data-t="${
                    standalone
                        ? 'online_report'
                        : 'workspace'
                }"
            ></a>

        </div>
    `;
}
