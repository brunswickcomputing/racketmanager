/**
 * @jest-environment jsdom
 */

import { createPaymentRequest } from '../../../../src/js/features/payments/stripe-api.js';

describe('features/payments/stripe-api', () => {
    const originalFetch = globalThis.fetch;
    const originalAjaxVar = window.ajax_var;

    beforeEach(() => {
        jest.clearAllMocks();
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'test-nonce'
        };
        globalThis.fetch = jest.fn();
    });

    afterEach(() => {
        if (originalFetch !== undefined) {
            globalThis.fetch = originalFetch;
        } else {
            delete globalThis.fetch;
        }
        window.ajax_var = originalAjaxVar;
        jest.restoreAllMocks();
    });

    describe('callback mode (legacy compatibility)', () => {
        test('calls callback with client secret on fetch success and passes security nonce', (done) => {
            globalThis.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: 'pi_secret_cb_123'
                })
            });

            createPaymentRequest('entry-1', 'inv-1', 'tourn-1', 'player-1', (result) => {
                try {
                    expect(result).toBe('pi_secret_cb_123');
                    expect(globalThis.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                        method: 'POST',
                        body: expect.any(String)
                    }));
                    const body = globalThis.fetch.mock.calls[0][1].body;
                    expect(body).toContain('tournament_entry=entry-1');
                    expect(body).toContain('invoiceId=inv-1');
                    expect(body).toContain('tournamentId=tourn-1');
                    expect(body).toContain('playerId=player-1');
                    expect(body).toContain('action=racketmanager_tournament_payment_create');
                    expect(body).toContain('security=test-nonce');
                    done();
                } catch (e) {
                    done(e);
                }
            });
        });

        test('calls callback with error message on fetch response with success: false', (done) => {
            globalThis.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: false,
                    data: 'Payment creation failed'
                })
            });

            createPaymentRequest('entry-1', 'inv-1', 'tourn-1', 'player-1', (result) => {
                try {
                    expect(result).toBe('Payment creation failed');
                    done();
                } catch (e) {
                    done(e);
                }
            });
        });

        test('calls callback with statusText when fetch response is not ok and json parse fails', (done) => {
            globalThis.fetch.mockResolvedValueOnce({
                ok: false,
                statusText: 'Bad Request',
                json: async () => {
                    throw new Error('Not JSON');
                }
            });

            createPaymentRequest('entry-1', 'inv-1', null, null, (result) => {
                try {
                    expect(result).toBe('Bad Request');
                    done();
                } catch (e) {
                    done(e);
                }
            });
        });

        test('calls callback with network error message on fetch rejection', (done) => {
            globalThis.fetch.mockRejectedValueOnce(new Error('Network failure'));

            createPaymentRequest('entry-1', 'inv-1', null, null, (result) => {
                try {
                    expect(result).toBe('Network failure');
                    done();
                } catch (e) {
                    done(e);
                }
            });
        });

        test('invokes callback immediately with error if config/ajax url is missing', (done) => {
            window.ajax_var = { url: '', ajax_nonce: '' };

            createPaymentRequest('entry-1', 'inv-1', null, null, (result) => {
                try {
                    expect(result).toBe('Ajax configuration is missing.');
                    expect(globalThis.fetch).not.toHaveBeenCalled();
                    done();
                } catch (e) {
                    done(e);
                }
            });
        });

        test('swallows errors thrown by callback on completion without crashing or rethrowing', async () => {
            globalThis.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: 'pi_secret'
                })
            });
            const callback = jest.fn(() => {
                throw new Error('Consumer callback error');
            });

            await expect(createPaymentRequest('entry-1', 'inv-1', null, null, callback)).resolves.toBeUndefined();
            expect(callback).toHaveBeenCalledWith('pi_secret');
        });

        test('swallows errors thrown by callback on early exit when ajax config is missing', async () => {
            window.ajax_var = { url: '', ajax_nonce: '' };
            const callback = jest.fn(() => {
                throw new Error('Consumer callback error on missing config');
            });

            await expect(createPaymentRequest('entry-1', 'inv-1', null, null, callback)).resolves.toBeUndefined();
            expect(callback).toHaveBeenCalledWith('Ajax configuration is missing.');
        });

        test('returns Promise resolving to undefined when callback is provided', async () => {
            globalThis.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: 'pi_secret'
                })
            });

            const returnVal = await createPaymentRequest('entry-1', 'inv-1', null, null, () => {});
            expect(returnVal).toBeUndefined();
        });
    });

    describe('promise mode (modern modules)', () => {
        test('throws error if ajax URL is missing', async () => {
            window.ajax_var = { url: '', ajax_nonce: '' };

            await expect(createPaymentRequest('entry-x', 'inv-x', null, null))
                .rejects.toThrow('Ajax configuration is missing. Please reload the page.');
        });

        test('resolves with client_secret on fetch success and includes security nonce in form body', async () => {
            globalThis.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: 'pi_secret_modern_456'
                })
            });

            const result = await createPaymentRequest('entry-2', 'inv-2', 'tourn-2', 'player-2');
            expect(result).toBe('pi_secret_modern_456');
            expect(globalThis.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('security=test-nonce')
            }));
        });

        test('handles fetch returning {success: false, data: "string message"} by rejecting with message', async () => {
            globalThis.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: false,
                    data: 'Server refused payment creation'
                })
            });

            await expect(createPaymentRequest('entry-fail', 'inv-fail', null, null))
                .rejects.toThrow('Server refused payment creation');
        });

        test('handles fetch returning {success: false, data: {message: "msg"}} by rejecting with message', async () => {
            globalThis.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: false,
                    data: { message: 'Object error message' }
                })
            });

            await expect(createPaymentRequest('entry-fail', 'inv-fail', null, null))
                .rejects.toThrow('Object error message');
        });

        test('handles fetch network error by rejecting', async () => {
            globalThis.fetch.mockRejectedValueOnce(new Error('Fetch network error'));

            await expect(createPaymentRequest('entry-3', 'inv-3', 'tourn-3', 'player-3'))
                .rejects.toThrow('Fetch network error');
        });

        test('rejects with default message when response has success: false and no message', async () => {
            globalThis.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: false
                })
            });

            await expect(createPaymentRequest('entry-3', 'inv-3', null, null))
                .rejects.toThrow('Unable to create payment.');
        });
    });
});
