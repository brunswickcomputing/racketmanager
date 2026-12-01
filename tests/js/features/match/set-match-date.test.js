import { setMatchDate, initializeSetMatchDate } from '../../../../src/js/features/match/set-match-date';
import { matchHeader } from '../../../../src/js/features/match/match-header';

jest.mock('../../../../src/js/features/match/match-header', () => ({
  matchHeader: jest.fn(),
}));

describe('setMatchDate', () => {
  let link;
  let form;
  const originalFetch = global.fetch;

  beforeEach(() => {
    document.body.innerHTML = `
      <div id="matchOptionsAlert" style="display:none;">
        <div id="alertMatchOptionsResponse"></div>
      </div>
      <div id="matchAlert" style="display:none;">
        <div id="matchAlertResponse"></div>
      </div>
      <div id="matchDateAlert" style="display:none;">
        <div id="alertMatchDateResponse"></div>
      </div>
      <div id="match-tournament-date-header"></div>
      <form id="testForm">
        <input type="hidden" name="match_id" value="123" />
        <input type="date" id="schedule-date" name="schedule-date" value="2026-05-01" />
        <div id="schedule-dateFeedback"></div>
        <button type="button" id="submitBtn">Submit</button>
      </form>
    `;

    link = document.getElementById('submitBtn');
    form = document.getElementById('testForm');
  });

  afterEach(() => {
    global.fetch = originalFetch;
    jest.clearAllMocks();
  });

  test('calls fetch with correct data and handles success for league when no modal exists', async () => {
    const response = {
      success: true,
      data: {
        msg: 'Date updated',
        modal: 'nonExistentModal',
        match_id: 123,
        schedule_date: '2026-05-01'
      }
    };

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => response
    });

    await setMatchDate(link, false);

    expect(global.fetch).toHaveBeenCalledWith(
      expect.any(String),
      expect.objectContaining({
        method: 'POST',
        body: expect.stringContaining('action=racketmanager_set_fixture_date')
      })
    );

    expect(document.getElementById('matchOptionsAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('alertMatchOptionsResponse').innerHTML).toBe('Date updated');
    expect(document.getElementById('matchDateAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('alertMatchDateResponse').innerHTML).toBe('Date updated');
    expect(matchHeader).toHaveBeenCalledWith(123);
  });

  test('keeps modal open on league success when button is inside modal and defers matchHeader', async () => {
    const modalDiv = document.createElement('div');
    modalDiv.id = 'containerModal';
    modalDiv.className = 'modal';
    const formEl = document.getElementById('testForm');
    modalDiv.appendChild(formEl);
    document.body.appendChild(modalDiv);

    const response = {
      success: true,
      data: {
        msg: 'Date updated',
        modal: 'containerModal',
        match_id: 123,
        schedule_date: '2026-05-01'
      }
    };

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => response
    });

    await setMatchDate(link, false);

    expect(document.getElementById('matchOptionsAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('matchDateAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('alertMatchDateResponse').innerHTML).toBe('Date updated');
    expect(matchHeader).not.toHaveBeenCalled();

    // Trigger modal hidden event natively
    modalDiv.dispatchEvent(new Event('hidden.bs.modal'));
    expect(matchHeader).toHaveBeenCalledWith(123);
  });

  test('does not stack hidden.bs.modal listeners when saved multiple times while modal stays open', async () => {
    const modalDiv = document.createElement('div');
    modalDiv.id = 'containerModalMulti';
    modalDiv.className = 'modal';
    const formEl = document.getElementById('testForm');
    modalDiv.appendChild(formEl);
    document.body.appendChild(modalDiv);

    const response = {
      success: true,
      data: {
        msg: 'Date updated',
        modal: 'containerModalMulti',
        match_id: 123,
        schedule_date: '2026-05-01'
      }
    };

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => response
    });

    // Save first time
    await setMatchDate(link, false);
    // Save second time while modal is still open
    await setMatchDate(link, false);

    expect(matchHeader).not.toHaveBeenCalled();

    // Dismiss modal once
    modalDiv.dispatchEvent(new Event('hidden.bs.modal'));

    // Should call matchHeader exactly once, not twice
    expect(matchHeader).toHaveBeenCalledTimes(1);
    expect(matchHeader).toHaveBeenCalledWith(123);
  });

  test('keeps modal open on league success and defers matchHeader until modal is hidden', async () => {
    const modalDiv = document.createElement('div');
    modalDiv.id = 'testModal';
    modalDiv.className = 'modal show';
    document.body.appendChild(modalDiv);

    const response = {
      success: true,
      data: {
        msg: 'Date updated',
        modal: 'testModal',
        match_id: 123,
        schedule_date: '2026-05-01'
      }
    };

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => response
    });

    await setMatchDate(link, false);

    expect(document.getElementById('matchOptionsAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('matchDateAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('alertMatchDateResponse').innerHTML).toBe('Date updated');
    // matchHeader should NOT be called immediately while modal is open
    expect(matchHeader).not.toHaveBeenCalled();

    // Trigger modal hidden event natively
    modalDiv.dispatchEvent(new Event('hidden.bs.modal'));
    expect(matchHeader).toHaveBeenCalledWith(123);
  });

  test('handles success for tournament', async () => {
    const response = {
      success: true,
      data: {
        msg: 'Tournament date updated',
        modal: 'tournamentModal',
        schedule_date: '2026-06-01'
      }
    };

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => response
    });

    await setMatchDate(link, true);

    expect(document.getElementById('matchAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('matchAlertResponse').innerHTML).toBe('Tournament date updated');
    expect(document.getElementById('matchDateAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('alertMatchDateResponse').innerHTML).toBe('Tournament date updated');
    expect(document.getElementById('match-tournament-date-header').innerHTML).toBe('2026-06-01');
    expect(matchHeader).not.toHaveBeenCalled();
  });

  test('handles error response when date is not changed', async () => {
    const errorResponse = {
      success: false,
      status: 400,
      data: {
        msg: 'Unable to set fixture date',
        err_flds: ['schedule-date'],
        err_msgs: ['Date not changed']
      }
    };

    global.fetch = jest.fn().mockResolvedValue({
      ok: false,
      status: 400,
      statusText: 'Bad Request',
      json: async () => errorResponse
    });

    await setMatchDate(link, false);

    expect(document.getElementById('matchDateAlert').classList.contains('alert--danger')).toBe(true);
    expect(document.getElementById('alertMatchDateResponse').innerHTML).toBe('Unable to set fixture date');
    expect(document.getElementById('schedule-dateFeedback').innerHTML).toBe('Date not changed');
    expect(document.getElementById('schedule-date').classList.contains('is-invalid')).toBe(true);
  });

  test('exits early if link or link.form is missing', async () => {
    global.fetch = jest.fn();
    await setMatchDate(null);
    await setMatchDate({});
    await setMatchDate({ form: null });
    expect(global.fetch).not.toHaveBeenCalled();
  });

  test('handles success when schedule_date is missing', async () => {
    const response = {
      success: true,
      data: {
        msg: 'Date cleared',
        modal: 'testModal',
        match_id: 123
      }
    };

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => response
    });

    await setMatchDate(link, false);

    expect(document.getElementById('matchOptionsAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('matchDateAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('alertMatchDateResponse').innerHTML).toBe('Date cleared');
    expect(matchHeader).not.toHaveBeenCalled();
  });

  test('initializeSetMatchDate uses tournament alerts and header for delegated tournament action', async () => {
    document.body.innerHTML += `
      <form id="actionForm">
        <button id="actionBtn" data-action="set-match-date" data-is-tournament="true"></button>
      </form>
    `;

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        success: true,
        data: {
          msg: 'Tournament date updated',
          match_id: 456,
          schedule_date: '2026-06-01'
        }
      })
    });

    initializeSetMatchDate();
    const btn = document.getElementById('actionBtn');
    btn.click();

    await new Promise((resolve) => setTimeout(resolve, 0));

    expect(global.fetch).toHaveBeenCalledWith(
      expect.any(String),
      expect.objectContaining({
        method: 'POST',
        body: expect.stringContaining('action=racketmanager_set_fixture_date')
      })
    );
    expect(document.getElementById('matchAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('matchAlertResponse').innerHTML).toBe('Tournament date updated');
    expect(document.getElementById('match-tournament-date-header').innerHTML).toBe('2026-06-01');
    expect(matchHeader).not.toHaveBeenCalled();
  });

  test('initializeSetMatchDate uses league alerts when tournament data attribute is absent', async () => {
    document.body.innerHTML += `
      <form id="actionForm">
        <button id="actionBtn" data-action="set-match-date"></button>
      </form>
    `;

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        success: true,
        data: {
          msg: 'League date updated',
          match_id: 789,
          schedule_date: '2026-07-01'
        }
      })
    });

    initializeSetMatchDate();
    document.getElementById('actionBtn').click();

    await new Promise((resolve) => setTimeout(resolve, 0));

    expect(document.getElementById('matchOptionsAlert').classList.contains('alert--success')).toBe(true);
    expect(document.getElementById('alertMatchOptionsResponse').innerHTML).toBe('League date updated');
    expect(document.getElementById('matchAlert').classList.contains('alert--success')).toBe(false);
    expect(matchHeader).toHaveBeenCalledWith(789);
  });

  test('initializeSetMatchDate does not intercept clicks on input elements with data-action="set-match-date"', async () => {
    document.body.innerHTML += `
      <form id="adminMatchForm">
        <input type="date" id="adminDateInput" data-action="set-match-date" value="2026-10-15">
      </form>
    `;

    global.fetch = jest.fn();
    initializeSetMatchDate();

    const input = document.getElementById('adminDateInput');
    const event = new MouseEvent('click', { bubbles: true, cancelable: true });
    input.dispatchEvent(event);

    await new Promise((resolve) => setTimeout(resolve, 0));

    expect(event.defaultPrevented).toBe(false);
    expect(global.fetch).not.toHaveBeenCalled();
  });
});
