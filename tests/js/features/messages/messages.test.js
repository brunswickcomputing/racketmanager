/**
 * @jest-environment jsdom
 */

import { getMessage, deleteMessage, deleteMessages, initializeMessages } from '../../../../src/js/features/messages/messages.js';

describe('features/messages/messages', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'msg-nonce-test'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('getMessage', () => {
        test('requests message, updates read/unread count, and injects output', async () => {
            document.body.innerHTML = `
                <div id="messageDetailDisplay"></div>
                <div id="message-summary-42" class="message-summary unread"></div>
                <div id="message_detail" style="display: none;"></div>
                <div id="read-messages">5</div>
                <div id="unread-messages">3</div>
                <div id="messagesAlert"><div id="messagesAlertResponse"></div></div>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: {
                        status: '1',
                        output: '<p>Message content body</p>'
                    }
                })
            });

            const fakeEvt = { preventDefault: jest.fn() };
            await getMessage(fakeEvt, 42);

            expect(fakeEvt.preventDefault).toHaveBeenCalled();
            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_get_message'),
            }));
            const bodyStr = global.fetch.mock.calls[0][1].body;
            expect(bodyStr).toContain('message_id=42');
            expect(bodyStr).toContain('security=msg-nonce-test');

            expect(document.getElementById('message-summary-42').className).toContain('selected');
            expect(document.getElementById('message-summary-42').className).toContain('read');
            expect(document.getElementById('read-messages').textContent).toBe('6');
            expect(document.getElementById('unread-messages').textContent).toBe('2');
            expect(document.getElementById('message_detail').innerHTML).toBe('<p>Message content body</p>');
            expect(document.getElementById('message_detail').style.display).not.toBe('none');
            expect(document.getElementById('messageDetailDisplay').classList.contains('is-loading')).toBe(false);
        });

        test('handles getMessage error callback', async () => {
            document.body.innerHTML = `
                <div id="messageDetailDisplay"></div>
                <div id="messagesAlert" style="display: none;"><div id="messagesAlertResponse"></div></div>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: false,
                status: 404,
                json: async () => ({ data: { message: 'Message not found' } })
            });

            await getMessage(null, 99);

            expect(document.getElementById('messagesAlertResponse').textContent).toContain('Message not found');
            expect(document.getElementById('messagesAlert').style.display).not.toBe('none');
        });
    });

    describe('deleteMessage', () => {
        test('aborts if confirm returns false', async () => {
            const spyConfirm = jest.spyOn(window, 'confirm').mockReturnValue(false);

            await deleteMessage(null, 10);

            expect(spyConfirm).toHaveBeenCalled();
            expect(global.fetch).not.toHaveBeenCalled();

            spyConfirm.mockRestore();
        });

        test('deletes message on confirm and updates DOM', async () => {
            const spyConfirm = jest.spyOn(window, 'confirm').mockReturnValue(true);
            document.body.innerHTML = `
                <div id="message-summary-10"></div>
                <div id="message_detail"></div>
                <div id="messagesAlert"><div id="messagesAlertResponse"></div></div>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: {
                        success: true,
                        output: 'Message deleted successfully'
                    }
                })
            });

            await deleteMessage(null, 10);

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_delete_message'),
            }));
            const bodyStr = global.fetch.mock.calls[0][1].body;
            expect(bodyStr).toContain('message_id=10');

            expect(document.getElementById('message-summary-10').style.display).toBe('none');
            expect(document.getElementById('message_detail').textContent).toBe('Message deleted successfully');

            spyConfirm.mockRestore();
        });
    });

    describe('deleteMessages', () => {
        test('deletes multiple messages on confirm', async () => {
            const spyConfirm = jest.spyOn(window, 'confirm').mockReturnValue(true);
            document.body.innerHTML = `
                <div class="inbox">Msg 1</div>
                <div class="inbox">Msg 2</div>
                <div id="inbox-messages">2</div>
                <div id="message_detail"></div>
                <div id="messagesAlert"><div id="messagesAlertResponse"></div></div>
                <form id="msgForm">
                    <input name="msg_ids[]" value="1" />
                    <button id="delBtn" type="button"></button>
                </form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: {
                        success: true,
                        type: 'inbox',
                        output: 'All inbox messages deleted'
                    }
                })
            });

            const btn = document.getElementById('delBtn');
            await deleteMessages(null, btn);

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_delete_messages')
            }));

            expect(document.querySelectorAll('.inbox')[0].style.display).toBe('none');
            expect(document.getElementById('inbox-messages').textContent).toBe('0');
            expect(document.getElementById('message_detail').textContent).toBe('All inbox messages deleted');

            spyConfirm.mockRestore();
        });
    });

    describe('initializeMessages', () => {
        test('delegates click on message list and delete buttons', async () => {
            const spyConfirm = jest.spyOn(window, 'confirm').mockReturnValue(true);
            document.body.innerHTML = `
                <div class="message-summary" data-message-id="77"></div>
                <button id="deleteMessage" data-msg-id="77"></button>
                <form id="toolbarForm">
                    <button id="deleteMessages"></button>
                </form>
            `;

            global.fetch.mockResolvedValue({
                ok: true,
                json: async () => ({ success: true, data: { output: '' } })
            });

            initializeMessages();

            document.querySelector('.message-summary').click();
            expect(global.fetch).toHaveBeenCalledTimes(1);

            document.getElementById('deleteMessage').click();
            expect(global.fetch).toHaveBeenCalledTimes(2);

            document.getElementById('deleteMessages').click();
            expect(global.fetch).toHaveBeenCalledTimes(3);

            spyConfirm.mockRestore();
        });
    });
});
