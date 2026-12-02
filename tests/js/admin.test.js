import { describe, expect, it } from 'vitest';

import {
    astrologerState,
    canExtendTrial,
    cleanQuery,
    propertyPairs,
    stateTone,
    subscriptionState,
    TRIAL_EXTENSION_DAYS,
} from '@/lib/admin';

import en from '../../resources/js/i18n/locales/en.json';

describe('astrologerState', () => {
    const base = { suspended_at: null, email_verified: true, practice: { deletes_at: null } };

    it('shows the state that matters most', () => {
        expect(astrologerState(base)).toBe('active');
        expect(astrologerState({ ...base, email_verified: false })).toBe('unverified');
        expect(astrologerState({ ...base, practice: { deletes_at: '2026-11-07T12:00:00Z' } })).toBe('closing');
        expect(astrologerState({ ...base, email_verified: false, suspended_at: '2026-10-09T08:00:00Z' })).toBe(
            'suspended',
        );
        expect(astrologerState({ ...base, practice: null })).toBe('active');
    });

    it('has a label and a tone for every state', () => {
        for (const state of ['active', 'unverified', 'closing', 'suspended']) {
            expect(en.admin.astrologers.statuses[state]).toBeTruthy();
            expect(typeof stateTone(state)).toBe('string');
        }
        expect(stateTone('suspended')).toBe('b-danger');
    });
});

describe('the trial or plan (B1)', () => {
    const now = new Date('2026-12-02T12:00:00Z');
    const trial = { status: 'trialing', plan: null, trial_ends_at: '2026-12-16T10:00:00Z' };

    it('shows the trial with its end, a plan, or read-only', () => {
        expect(subscriptionState(trial, now)).toEqual({
            key: 'trial',
            tone: 'b-info',
            plan: null,
            date: '2026-12-16T10:00:00Z',
        });
        expect(subscriptionState({ status: 'active', plan: 'solo', trial_ends_at: null }, now)).toMatchObject({
            key: 'active',
            plan: 'solo',
            tone: 'b-ok',
        });
        expect(subscriptionState({ status: 'past_due', plan: 'professional' }, now)).toMatchObject({ key: 'pastDue' });
        expect(subscriptionState({ status: 'cancelled', plan: 'professional' }, now)).toMatchObject({
            key: 'cancelled',
        });
        expect(subscriptionState({ status: 'expired', plan: null }, now)).toMatchObject({
            key: 'trialEnded',
            tone: 'b-danger',
        });
        expect(subscriptionState({ status: 'expired', plan: 'solo' }, now)).toMatchObject({
            key: 'planEnded',
            plan: 'solo',
        });
        expect(subscriptionState(null, now)).toBeNull();
    });

    it('reads a trial whose end has passed as ended before the sweep stores it', () => {
        expect(subscriptionState({ ...trial, trial_ends_at: '2026-12-01T10:00:00Z' }, now).key).toBe('trialEnded');
    });

    it('has words for every state', () => {
        for (const key of ['trial', 'trialEnded', 'planEnded', 'active', 'pastDue', 'cancelled']) {
            expect(en.admin.astrologer.subscription[key], key).toBeTruthy();
        }
    });

    it('offers to extend a trial, or a trial that ended, by 7 or 14 days', () => {
        const astrologer = (subscription, deletes_at = null) => ({ subscription, practice: { deletes_at } });

        expect(TRIAL_EXTENSION_DAYS).toEqual([7, 14]);
        expect(canExtendTrial(astrologer(trial))).toBe(true);
        expect(canExtendTrial(astrologer({ status: 'expired', plan: null }))).toBe(true);
        // A paid plan or a closing practice: the server answers 409.
        expect(canExtendTrial(astrologer({ status: 'expired', plan: 'solo' }))).toBe(false);
        expect(canExtendTrial(astrologer({ status: 'active', plan: 'professional' }))).toBe(false);
        expect(canExtendTrial(astrologer(trial, '2026-12-20T00:00:00Z'))).toBe(false);
        expect(canExtendTrial({ subscription: null, practice: null })).toBe(false);
        expect(en.admin.astrologer.actions.extendTrial.button).toBe('Extend trial');
        expect(en.tips.admin.actions.extendTrial).toBeTruthy();
    });
});

describe('propertyPairs', () => {
    it('lists names and counts, flattening lists and nested counts', () => {
        expect(propertyPairs({ screen: 'astrologers', filters: ['search', 'status'] })).toEqual([
            ['screen', 'astrologers'],
            ['filters', 'search, status'],
        ]);
        expect(propertyPairs({ payments_kept: 1, permanently: true, empty: null })).toEqual([
            ['payments kept', '1'],
            ['permanently', 'yes'],
        ]);
        expect(propertyPairs({ counts: { clients: 2, notes: 1 } })).toEqual([['counts', 'clients 2, notes 1']]);
    });

    it('copes with no properties', () => {
        expect(propertyPairs(null)).toEqual([]);
        expect(propertyPairs(undefined)).toEqual([]);
    });
});

describe('cleanQuery', () => {
    it('leaves out empty filters', () => {
        expect(cleanQuery({ email: '', event: 'login', warnings: false, from: null, page: 2 })).toEqual({
            event: 'login',
            page: 2,
        });
    });
});

describe('audit event labels', () => {
    it('has a label for the events the old settings page knew and the new ones', () => {
        for (const event of [
            'login',
            'login_failed',
            'client_erased',
            'admin_viewed',
            'account_suspended',
            'feedback_sent',
            'subscription_expired',
            'trial_extended',
        ]) {
            expect(en.admin.events[event]).toBeTruthy();
        }
    });
});
