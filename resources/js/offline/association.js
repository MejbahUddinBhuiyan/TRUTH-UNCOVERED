import { draftFingerprint, isGuestOwner } from './storage.js';

function error(code) {
    return Object.assign(new Error(code), { code });
}

/** Copy selected, unlocked guest drafts; retain the source until the user deletes it. */
export async function associateDrafts(source, destination, selectedIds, { confirmedOwner, consent = false } = {}) {
    if (consent !== true) throw error('CONSENT_REQUIRED');
    if (!source || !destination || !isGuestOwner(source.owner)
        || !/^[1-9]\d{0,63}$/.test(destination.owner)
        || String(confirmedOwner) !== destination.owner || source.owner === destination.owner) {
        throw error('ACCOUNT_MISMATCH');
    }
    if (source.locked || destination.locked) throw error('VAULT_LOCKED');
    if (!Array.isArray(selectedIds) || selectedIds.length < 1 || selectedIds.length > 100
        || new Set(selectedIds).size !== selectedIds.length) throw error('INVALID_SELECTION');

    const results = [];
    for (const id of selectedIds) {
        try {
            const original = await source.get(id);
            if (!original) throw error('DRAFT_NOT_FOUND');
            if (original.sync.associatedTo && original.sync.associatedTo !== destination.owner) throw error('ASSOCIATION_CONFLICT');
            const imported = await destination.importDraft(original, { sourceOwner: source.owner });
            const verified = await destination.get(id);
            if (!verified || await draftFingerprint(verified) !== await draftFingerprint(original)) throw error('ASSOCIATION_FAILED');

            // The receipt follows verified destination persistence. An interruption
            // before this write leaves both copies intact and a retry is idempotent.
            if (original.sync.associatedTo !== destination.owner || original.sync.association?.version !== original.version) {
                await source.updateSync({
                    id, expectedVersion: original.version, expectedSyncRevision: original.syncRevision,
                    changes: { associatedTo: destination.owner, association: {
                        owner: destination.owner, id, version: original.version,
                        fingerprint: await draftFingerprint(original), confirmedAt: new Date().toISOString(),
                    } },
                });
            }
            results.push({ id, version: original.version, owner: destination.owner,
                status: imported.imported ? 'associated' : 'already_associated' });
        } catch (reason) {
            results.push({ id, status: ['VERSION_CONFLICT', 'SYNC_CONFLICT', 'ASSOCIATION_CONFLICT'].includes(reason.code)
                ? 'conflict' : 'failed', code: reason.code || reason.name || 'ASSOCIATION_FAILED' });
        }
    }
    return results;
}
