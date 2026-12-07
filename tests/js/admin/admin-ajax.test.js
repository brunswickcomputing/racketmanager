/**
 * Tests for admin AJAX and utility calculation methods.
 */
import {
  amendDate,
  setNumMatchDays,
  setEndDate,
  initSeasonCalculations,
  getImportOption,
  setMatchDate,
  setMatchDayPopUp,
  setEventName,
  setTournamentOpenDate,
  sendFixtures,
  notifyTournamentEntryOpen,
  notify_open,
  emailConstitution,
  notifyTeams,
  insertHomeStadium,
  saveAddPoints,

} from '../../../src/js/features/admin/admin-ajax';

describe('Admin feature: admin-ajax functions', () => {
  let container;
  let originalFetch;
  let mockFetch;

  const lastFetchCall = () => {
    const calls = mockFetch.mock.calls;
    if (calls.length === 0) return null;
    const call = calls[calls.length - 1];
    const url = call[0];
    const options = call[1];
    const params = new URLSearchParams(options.body);
    const bodyObj = {};
    for (const [k, v] of params.entries()) {
      bodyObj[k] = v;
    }
    return { url, options, data: bodyObj };
  };

  beforeEach(() => {
    window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'test-nonce-123' };
    originalFetch = global.fetch;
    mockFetch = jest.fn();
    global.fetch = mockFetch;

    container = document.createElement('div');
    document.body.appendChild(container);
  });

  afterEach(() => {
    document.body.removeChild(container);
    if (originalFetch !== undefined) {
      global.fetch = originalFetch;
    } else {
      delete global.fetch;
    }
    jest.useRealTimers();
    jest.clearAllMocks();
  });

  describe('amendDate', () => {
    it('adjusts dates forward and backward correctly', () => {
      expect(amendDate('2026-05-10', 7)).toBe('2026-05-17');
      expect(amendDate('2026-05-10', -5)).toBe('2026-05-05');
    });
  });

  describe('setNumMatchDays', () => {
    it('calculates match days for single round robin with even number of teams', () => {
      container.innerHTML = `
        <input type="number" id="max_teams" value="6">
        <input type="checkbox" id="homeAwayTrue">
        <input type="number" id="num_match_days" value="0">
      `;
      setNumMatchDays();
      expect(container.querySelector('#num_match_days').value).toBe('5');
    });

    it('calculates match days for home and away with odd number of teams', () => {
      container.innerHTML = `
        <input type="number" id="max_teams" value="5">
        <input type="checkbox" id="homeAwayTrue" checked>
        <input type="number" id="num_match_days" value="0">
      `;
      setNumMatchDays();
      // 5 teams odd -> rounded up to 6 -> (6-1)*2 = 10
      expect(container.querySelector('#num_match_days').value).toBe('10');
    });

    it('automatically chains setEndDate calculation when max_teams or homeAway changes', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="league">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="">
        <input type="number" id="round_length" value="7">
        <input type="number" id="filler_weeks" value="0">
        <input type="number" id="home_away_diff" value="0">
        <input type="number" id="max_teams" value="6">
        <input type="checkbox" id="homeAwayTrue" checked>
        <input type="number" id="num_match_days" value="0">
      `;
      setNumMatchDays();
      // max_teams = 6, homeAway = true -> num_match_days = (6 - 1) * 2 = 10
      expect(container.querySelector('#num_match_days').value).toBe('10');
      // roundLengthWeeks = 1, endDateGapWeeks = (1 * 10) + 0 + 0 = 10 weeks = 70 days, endDateGap = 69 days
      // 2026-06-01 + 69 days = 2026-08-09
      expect(container.querySelector('#dateEnd').value).toBe('2026-08-09');
    });
  });

  describe('setEndDate', () => {
    it('calculates end date for a league competition', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="league">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="">
        <input type="number" id="round_length" value="7">
        <input type="number" id="filler_weeks" value="1">
        <input type="number" id="home_away_diff" value="0">
        <input type="number" id="num_match_days" value="4">
      `;
      setEndDate();
      // roundLengthWeeks = 7/7 = 1
      // endDateGapWeeks = (1 * 4) + 1 + 0 = 5 weeks = 35 days
      // endDateGap = 35 - 1 = 34 days
      // 2026-06-01 + 34 days = 2026-07-05
      expect(container.querySelector('#dateEnd').value).toBe('2026-07-05');
    });

    it('does nothing when competitionType is not league or missing', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="cup">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="">
        <input type="number" id="round_length" value="7">
        <input type="number" id="num_match_days" value="4">
      `;
      setEndDate();
      expect(container.querySelector('#dateEnd').value).toBe('');

      // When competitionType element is absent
      container.innerHTML = `<input type="date" id="dateEnd" value="">`;
      setEndDate();
      expect(container.querySelector('#dateEnd').value).toBe('');
    });

    it('defaults filler_weeks and home_away_diff to 0 when empty or NaN', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="league">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="">
        <input type="number" id="round_length" value="7">
        <input type="text" id="filler_weeks" value="invalid">
        <input type="text" id="home_away_diff" value="">
        <input type="number" id="num_match_days" value="2">
      `;
      setEndDate();
      // roundLengthWeeks = 1; endDateGapWeeks = (1 * 2) + 0 + 0 = 2 weeks = 14 days; endDateGap = 13 days
      // 2026-06-01 + 13 days = 2026-06-14
      expect(container.querySelector('#dateEnd').value).toBe('2026-06-14');
    });

    it('does nothing when dateStart, roundLengthWeeks, numMatchDays, or dateEnd is missing/zero', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="league">
        <input type="date" id="dateStart" value="">
        <input type="date" id="dateEnd" value="">
        <input type="number" id="round_length" value="0">
        <input type="number" id="num_match_days" value="0">
      `;
      setEndDate();
      expect(container.querySelector('#dateEnd').value).toBe('');
    });
  });

  describe('initSeasonCalculations', () => {
    it('populates num_match_days and dateEnd on initial league season form when empty', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="league">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="">
        <input type="number" id="round_length" value="7">
        <input type="number" id="filler_weeks" value="0">
        <input type="number" id="home_away_diff" value="0">
        <input type="number" id="max_teams" value="6">
        <input type="checkbox" id="homeAwayTrue" checked>
        <input type="number" id="num_match_days" value="0">
      `;

      initSeasonCalculations(container);

      expect(container.querySelector('#num_match_days').value).toBe('10');
      expect(container.querySelector('#dateEnd').value).toBe('2026-08-09');
    });

    it('preserves existing non-empty num_match_days and dateEnd on initialization', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="league">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="2026-09-30">
        <input type="number" id="round_length" value="7">
        <input type="number" id="filler_weeks" value="0">
        <input type="number" id="home_away_diff" value="0">
        <input type="number" id="max_teams" value="6">
        <input type="checkbox" id="homeAwayTrue" checked>
        <input type="number" id="num_match_days" value="12">
      `;

      initSeasonCalculations(container);

      expect(container.querySelector('#num_match_days').value).toBe('12');
      expect(container.querySelector('#dateEnd').value).toBe('2026-09-30');
    });

    it('calculates dateEnd if num_match_days is present but dateEnd is empty', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="league">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="">
        <input type="number" id="round_length" value="7">
        <input type="number" id="filler_weeks" value="0">
        <input type="number" id="home_away_diff" value="0">
        <input type="number" id="max_teams" value="6">
        <input type="number" id="num_match_days" value="10">
      `;

      initSeasonCalculations(container);

      expect(container.querySelector('#num_match_days').value).toBe('10');
      expect(container.querySelector('#dateEnd').value).toBe('2026-08-09');
    });

    it('is safe and does not modify anything if competitionType is not league and no league fields exist', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="tournament">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="">
      `;

      initSeasonCalculations(container);

      expect(container.querySelector('#dateEnd').value).toBe('');
    });

    it('preserves explicit saved dateEnd when match days are missing and max_teams is missing or 0', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="league">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="2026-09-15">
        <input type="number" id="round_length" value="7">
        <input type="number" id="filler_weeks" value="0">
        <input type="number" id="home_away_diff" value="0">
        <input type="number" id="max_teams" value="0">
        <input type="number" id="num_match_days" value="0">
      `;

      initSeasonCalculations(container);

      // Match days cannot be calculated and dateEnd already has a saved value, so dateEnd is preserved
      expect(container.querySelector('#num_match_days').value).toBe('0');
      expect(container.querySelector('#dateEnd').value).toBe('2026-09-15');
    });

    it('supports DocumentFragment as root container', () => {
      const fragment = document.createDocumentFragment();
      const wrapper = document.createElement('div');
      wrapper.innerHTML = `
        <input type="text" id="competitionType" value="league">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="">
        <input type="number" id="round_length" value="7">
        <input type="number" id="filler_weeks" value="0">
        <input type="number" id="home_away_diff" value="0">
        <input type="number" id="max_teams" value="6">
        <input type="checkbox" id="homeAwayTrue" checked>
        <input type="number" id="num_match_days" value="0">
      `;
      fragment.appendChild(wrapper);

      initSeasonCalculations(fragment);

      expect(fragment.querySelector('#num_match_days').value).toBe('10');
      expect(fragment.querySelector('#dateEnd').value).toBe('2026-08-09');
    });

    it('handles empty or invalid root gracefully', () => {
      expect(() => initSeasonCalculations(null)).not.toThrow();
      expect(() => initSeasonCalculations(undefined)).not.toThrow();
      expect(() => initSeasonCalculations({})).not.toThrow();
    });

    it('scopes lookups to root and does not mutate another container', () => {
      const container1 = document.createElement('div');
      const container2 = document.createElement('div');
      document.body.appendChild(container1);
      document.body.appendChild(container2);

      try {
        container1.innerHTML = `
          <input type="text" id="competitionType" value="league">
          <input type="date" id="dateStart" value="2026-06-01">
          <input type="date" id="dateEnd" value="">
          <input type="number" id="round_length" value="7">
          <input type="number" id="filler_weeks" value="0">
          <input type="number" id="home_away_diff" value="0">
          <input type="number" id="max_teams" value="4">
          <input type="checkbox" id="homeAwayTrue">
          <input type="number" id="num_match_days" value="0">
        `;

        container2.innerHTML = `
          <input type="text" id="competitionType" value="league">
          <input type="date" id="dateStart" value="2026-07-01">
          <input type="date" id="dateEnd" value="2026-07-31">
          <input type="number" id="round_length" value="7">
          <input type="number" id="filler_weeks" value="0">
          <input type="number" id="home_away_diff" value="0">
          <input type="number" id="max_teams" value="8">
          <input type="checkbox" id="homeAwayTrue">
          <input type="number" id="num_match_days" value="7">
        `;

        initSeasonCalculations(container1);

        // container1 calculated
        expect(container1.querySelector('#num_match_days').value).toBe('3');
        expect(container1.querySelector('#dateEnd').value).toBe('2026-06-21');

        // container2 untouched
        expect(container2.querySelector('#num_match_days').value).toBe('7');
        expect(container2.querySelector('#dateEnd').value).toBe('2026-07-31');
      } finally {
        document.body.removeChild(container1);
        document.body.removeChild(container2);
      }
    });
  });

  describe('getImportOption', () => {
    it('shows and hides relevant sections based on selection', () => {
      container.innerHTML = `
        <div id="competitions" style="display:none;"></div>
        <div id="events" style="display:none;"></div>
        <div id="leagues" style="display:none;"></div>
        <div id="seasons" style="display:none;"></div>
        <div id="clubs" style="display:none;"></div>
      `;

      getImportOption('table');
      expect(container.querySelector('#competitions').style.display).toBe('');
      expect(container.querySelector('#clubs').style.display).toBe('none');

      getImportOption('clubplayers');
      expect(container.querySelector('#clubs').style.display).toBe('');
      expect(container.querySelector('#competitions').style.display).toBe('none');

      getImportOption('players');
      expect(container.querySelector('#clubs').style.display).toBe('none');
      expect(container.querySelector('#competitions').style.display).toBe('none');
      expect(container.querySelector('#events').style.display).toBe('none');
      expect(container.querySelector('#leagues').style.display).toBe('none');
      expect(container.querySelector('#seasons').style.display).toBe('none');
    });
  });

  describe('setMatchDate and setMatchDayPopUp', () => {
    it('populates remaining rows in add mode for first row index', () => {
      container.innerHTML = `
        <input id="myDatePicker[1]" value="">
        <input id="myDatePicker[2]" value="">
        <input id="match_day_1" value="">
        <input id="match_day_2" value="">
      `;

      setMatchDate('2026-08-15', 0, 3, 'add');
      expect(container.querySelector('input[id="myDatePicker[1]"]').value).toBe('2026-08-15');
      expect(container.querySelector('input[id="myDatePicker[2]"]').value).toBe('2026-08-15');

      setMatchDayPopUp('Round 1', 0, 3, 'add');
      expect(container.querySelector('#match_day_1').value).toBe('Round 1');
      expect(container.querySelector('#match_day_2').value).toBe('Round 1');
    });
  });

  describe('setEventName', () => {
    it('generates event name from type and age limit if event name is empty', () => {
      container.innerHTML = `
        <input type="text" id="event_name" value="">
        <select id="type">
          <option value="singles" selected>Singles</option>
        </select>
        <input type="text" id="age_limit" value="18">
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('U18 Singles');
    });

    it('does not overwrite existing event name', () => {
      container.innerHTML = `
        <input type="text" id="event_name" value="Custom Name">
        <select id="type">
          <option value="singles" selected>Singles</option>
        </select>
        <input type="text" id="age_limit" value="18">
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('Custom Name');
    });

    it('formats event name without prefix when age limit is open', () => {
      container.innerHTML = `
        <input type="text" id="event_name" value="">
        <select id="type">
          <option value="doubles" selected>Doubles</option>
        </select>
        <input type="text" id="age_limit" value="open">
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('Doubles');
    });

    it('formats junior event names for boundary age limits (<= 21)', () => {
      container.innerHTML = `
        <input type="text" id="event_name" value="">
        <select id="type">
          <option value="singles" selected>Singles</option>
        </select>
        <input type="text" id="age_limit" value="21">
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('U21 Singles');
    });

    it('formats senior event names for boundary and senior age limits (>= 30)', () => {
      container.innerHTML = `
        <input type="text" id="event_name" value="">
        <select id="type">
          <option value="singles" selected>Singles</option>
        </select>
        <input type="text" id="age_limit" value="30">
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('O30 Singles');

      container.querySelector('#event_name').value = '';
      container.querySelector('#age_limit').value = '45';
      setEventName();
      expect(container.querySelector('#event_name').value).toBe('O45 Singles');
    });

    it('formats event name without prefix for intermediate age limits between 22 and 29', () => {
      container.innerHTML = `
        <input type="text" id="event_name" value="">
        <select id="type">
          <option value="singles" selected>Singles</option>
        </select>
        <input type="text" id="age_limit" value="25">
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('Singles');
    });

    it('formats event name without prefix when age limit is non-numeric', () => {
      container.innerHTML = `
        <input type="text" id="event_name" value="">
        <select id="type">
          <option value="singles" selected>Singles</option>
        </select>
        <input type="text" id="age_limit" value="invalid">
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('Singles');
    });

    it('does not modify event name if type element is missing or has no selected option', () => {
      container.innerHTML = `
        <input type="text" id="event_name" value="">
        <input type="text" id="age_limit" value="18">
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('');

      container.innerHTML = `
        <input type="text" id="event_name" value="">
        <select id="type"></select>
        <input type="text" id="age_limit" value="18">
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('');
    });

    it('does not modify event name if age limit element is missing or empty', () => {
      container.innerHTML = `
        <input type="text" id="event_name" value="">
        <select id="type">
          <option value="singles" selected>Singles</option>
        </select>
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('');

      container.innerHTML = `
        <input type="text" id="event_name" value="">
        <select id="type">
          <option value="singles" selected>Singles</option>
        </select>
        <input type="text" id="age_limit" value="">
      `;

      setEventName();
      expect(container.querySelector('#event_name').value).toBe('');
    });

    it('does not throw when event_name element does not exist in DOM', () => {
      container.innerHTML = `
        <select id="type">
          <option value="singles" selected>Singles</option>
        </select>
        <input type="text" id="age_limit" value="18">
      `;

      expect(() => setEventName()).not.toThrow();
    });
  });

  describe('setTournamentOpenDate', () => {
    const renderDom = (overrides = {}) => {
      container.innerHTML = `
        <input id="dateOpen" value="${overrides.dateOpen ?? ''}">
        <input id="dateStart" value="2026-07-01">
        <input id="dateClose" value="${overrides.dateClose ?? ''}">
        <input id="dateWithdraw" value="${overrides.dateWithdraw ?? ''}">
        <input id="grade" value="4">
        <div id="alert-dates" style="display:none;"></div>
        <div id="alert-dates-response"></div>
      `;
    };

    it('sends correct payload and sets dates and success alert on success', async () => {
      renderDom();
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({
          data: {
            msg: 'Dates calculated',
            date_open: '2026-05-01',
            date_closing: '2026-06-20',
            date_withdraw: '2026-06-25',
          },
        }),
      });

      await setTournamentOpenDate();
      expect(mockFetch).toHaveBeenCalledTimes(1);
      expect(lastFetchCall().url).toBe('/wp-admin/admin-ajax.php');
      expect(lastFetchCall().data).toEqual({
        dateStart: '2026-07-01',
        grade: '4',
        action: 'racketmanager_set_tournament_dates',
        security: 'test-nonce-123',
      });

      expect(container.querySelector('#dateOpen').value).toBe('2026-05-01');
      expect(container.querySelector('#dateClose').value).toBe('2026-06-20');
      expect(container.querySelector('#dateWithdraw').value).toBe('2026-06-25');
      expect(container.querySelector('#alert-dates-response').textContent).toBe('Dates calculated');
      expect(container.querySelector('#alert-dates').classList.contains('alert--success')).toBe(true);
      expect(container.querySelector('#alert-dates').style.display).not.toBe('none');
    });

    it('fades the success alert with fadeOutNotification timer', async () => {
      jest.useFakeTimers();
      renderDom();
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({
          data: { msg: 'ok', date_open: '', date_closing: '', date_withdraw: '' },
        }),
      });

      await setTournamentOpenDate();
      expect(container.querySelector('#alert-dates').style.display).toBe('');

      jest.advanceTimersByTime(10400);
      expect(container.querySelector('#alert-dates').style.display).toBe('none');
    });

    it('handles fadeOutNotification when element is null or notify DOM elements missing', async () => {
      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: { msg: 'ok' } }),
      });
      await expect(setTournamentOpenDate()).resolves.not.toThrow();

      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'err',
        json: async () => { throw new Error('Not JSON'); },
      });
      await expect(setTournamentOpenDate()).resolves.not.toThrow();
    });

    it('clears date fields when returned dates are empty string or null', async () => {
      renderDom({ dateOpen: '2026-01-01', dateClose: '2026-02-01', dateWithdraw: '2026-03-01' });
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({
          data: {
            msg: 'Dates reset',
            date_open: '',
            date_closing: '',
            date_withdraw: null,
          },
        }),
      });

      await setTournamentOpenDate();
      expect(container.querySelector('#dateOpen').value).toBe('');
      expect(container.querySelector('#dateClose').value).toBe('');
      expect(container.querySelector('#dateWithdraw').value).toBe('');
    });

    it('renders error message and adds alert--danger on request failure', async () => {
      renderDom();
      mockFetch.mockResolvedValueOnce({
        ok: false,
        json: async () => ({ data: 'Invalid tournament grade' }),
      });

      await setTournamentOpenDate();
      expect(container.querySelector('#alert-dates-response').innerHTML).toBe('Invalid tournament grade');
      expect(container.querySelector('#alert-dates').classList.contains('alert--danger')).toBe(true);
      expect(container.querySelector('#alert-dates').style.display).toBe('');
    });

    it('uses statusText when the failed request has no responseJSON', async () => {
      renderDom();
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Service Unavailable',
        json: async () => { throw new Error('Not JSON'); },
      });

      await setTournamentOpenDate();
      expect(container.querySelector('#alert-dates-response').textContent).toBe('Service Unavailable');
      expect(container.querySelector('#alert-dates').classList.contains('alert--danger')).toBe(true);
    });
  });

  describe('sendFixtures', () => {
    const renderDom = () => {
      container.innerHTML = `
        <div id="alert-season" style="display:none;"></div>
        <div id="alert-season-response"></div>
      `;
    };

    it('sends correct payload and sets success message', async () => {
      renderDom();
      const e = { preventDefault: jest.fn() };
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: { msg: 'Fixtures sent successfully' } }),
      });

      await sendFixtures(e, 42);
      expect(e.preventDefault).toHaveBeenCalled();
      expect(mockFetch).toHaveBeenCalledTimes(1);
      expect(lastFetchCall().data).toEqual({
        security: 'test-nonce-123',
        eventId: '42',
        action: 'racketmanager_send_fixtures',
      });

      expect(container.querySelector('#alert-season-response').textContent).toBe('Fixtures sent successfully');
      expect(container.querySelector('#alert-season').classList.contains('alert--success')).toBe(true);
      expect(container.querySelector('#alert-season').style.display).toBe('');
    });

    it('renders responseJSON message and adds alert--danger on error', async () => {
      renderDom();
      mockFetch.mockResolvedValueOnce({
        ok: false,
        json: async () => ({ data: 'No teams in event' }),
      });

      await sendFixtures({ preventDefault: jest.fn() }, 42);
      expect(container.querySelector('#alert-season-response').innerHTML).toBe('No teams in event');
      expect(container.querySelector('#alert-season').classList.contains('alert--danger')).toBe(true);
    });

    it('renders statusText when responseJSON is absent and handles missing notify elements', async () => {
      renderDom();
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Internal Error',
        json: async () => { throw new Error('Not JSON'); },
      });

      await sendFixtures({ preventDefault: jest.fn() }, 42);
      expect(container.querySelector('#alert-season-response').textContent).toBe('Internal Error');
      expect(container.querySelector('#alert-season').classList.contains('alert--danger')).toBe(true);

      // Missing notify DOM elements
      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({ ok: true, json: async () => ({}) });
      mockFetch.mockResolvedValueOnce({ ok: false, statusText: 'Error', json: async () => null });
      await expect(sendFixtures(null, 42)).resolves.not.toThrow();
      await expect(sendFixtures(null, 42)).resolves.not.toThrow();
    });
  });

  describe('notifyTournamentEntryOpen and notify_open', () => {
    it('posts racketmanager_notify_tournament_entries_open with tournament ID', async () => {
      container.innerHTML = `
        <div id="alert-tournaments" style="display:none;"></div>
        <div id="alert-tournaments-response"></div>
      `;
      const e = { preventDefault: jest.fn() };
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'Entries open email queued' }),
      });

      await notifyTournamentEntryOpen(e, 88);
      expect(e.preventDefault).toHaveBeenCalled();
      expect(lastFetchCall().data).toEqual({
        tournamentId: '88',
        action: 'racketmanager_notify_tournament_entries_open',
        security: 'test-nonce-123',
      });

      expect(container.querySelector('#alert-tournaments-response').textContent).toBe('Entries open email queued');
      expect(container.querySelector('#alert-tournaments').classList.contains('alert--success')).toBe(true);
      expect(container.querySelector('#alert-tournaments').style.display).toBe('');
    });

    it('renders error on tournament entries failure with responseJSON and statusText fallback, and handles missing elements', async () => {
      container.innerHTML = `
        <div id="alert-tournaments" style="display:none;"></div>
        <div id="alert-tournaments-response"></div>
      `;

      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Forbidden',
        json: async () => { throw new Error('Not JSON'); },
      });
      await notifyTournamentEntryOpen({ preventDefault: jest.fn() }, 88);
      expect(container.querySelector('#alert-tournaments-response').textContent).toBe('Forbidden');
      expect(container.querySelector('#alert-tournaments').classList.contains('alert--danger')).toBe(true);

      mockFetch.mockResolvedValueOnce({
        ok: false,
        json: async () => ({ data: 'Tournament full' }),
      });
      await notifyTournamentEntryOpen(null, 88);
      expect(container.querySelector('#alert-tournaments-response').innerHTML).toBe('Tournament full');

      // Missing elements
      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: 'ok' }) });
      mockFetch.mockResolvedValueOnce({ ok: false, statusText: 'Err', json: async () => null });
      await expect(notifyTournamentEntryOpen(null, 88)).resolves.not.toThrow();
      await expect(notifyTournamentEntryOpen(null, 88)).resolves.not.toThrow();
    });

    it('posts racketmanager_notify_competition_entries_open with competition ID and season', async () => {
      container.innerHTML = `
        <div id="alert-season" style="display:none;"></div>
        <div id="alert-season-response"></div>
      `;
      const e = { preventDefault: jest.fn() };
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'Competition entries open' }),
      });

      await notify_open(e, 14, '2026');
      expect(e.preventDefault).toHaveBeenCalled();
      expect(lastFetchCall().data).toEqual({
        competitionId: '14',
        season: '2026',
        action: 'racketmanager_notify_competition_entries_open',
        security: 'test-nonce-123',
      });

      expect(container.querySelector('#alert-season-response').textContent).toBe('Competition entries open');
      expect(container.querySelector('#alert-season').classList.contains('alert--success')).toBe(true);
      expect(container.querySelector('#alert-season').style.display).toBe('');
    });

    it('renders error on competition entries failure with statusText and responseJSON', async () => {
      container.innerHTML = `
        <div id="alert-season" style="display:none;"></div>
        <div id="alert-season-response"></div>
      `;

      mockFetch.mockResolvedValueOnce({
        ok: false,
        json: async () => ({ data: 'Season closed' }),
      });
      await notify_open({ preventDefault: jest.fn() }, 14, '2026');
      expect(container.querySelector('#alert-season-response').innerHTML).toBe('Season closed');
      expect(container.querySelector('#alert-season').classList.contains('alert--danger')).toBe(true);

      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Bad Gateway',
        json: async () => { throw new Error('Not JSON'); },
      });
      await notify_open(null, 14, '2026');
      expect(container.querySelector('#alert-season-response').textContent).toBe('Bad Gateway');

      // Missing elements
      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: 'ok' }) });
      mockFetch.mockResolvedValueOnce({ ok: false, statusText: 'Err', json: async () => null });
      await expect(notify_open(null, 14, '2026')).resolves.not.toThrow();
      await expect(notify_open(null, 14, '2026')).resolves.not.toThrow();
    });
  });

  describe('emailConstitution and notifyTeams', () => {
    it('emailConstitution posts racketmanager_email_constitution and displays success message with timed fade', async () => {
      jest.useFakeTimers();
      container.innerHTML = `<div id="notifyMessage-constitution" style="display:none;"></div>`;
      const e = { preventDefault: jest.fn() };
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'Constitution emailed' }),
      });

      await emailConstitution(e, 19);

      expect(e.preventDefault).toHaveBeenCalled();
      expect(lastFetchCall().data).toEqual({
        eventId: '19',
        action: 'racketmanager_email_constitution',
        security: 'test-nonce-123',
      });

      const el = container.querySelector('#notifyMessage-constitution');
      expect(el.textContent).toBe('Constitution emailed');
      expect(el.className).toBe('message-success');
      expect(el.style.display).toBe('');

      jest.advanceTimersByTime(10400);
      expect(el.style.display).toBe('none');
    });

    it('emailConstitution falls back to setTimeout when timer completes', async () => {
      jest.useFakeTimers();
      container.innerHTML = `<div id="notifyMessage-constitution" style="display:none;"></div>`;
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'Constitution emailed' }),
      });

      await emailConstitution(null, 19);

      const el = container.querySelector('#notifyMessage-constitution');
      expect(el.style.display).toBe('');
      jest.advanceTimersByTime(10400);
      expect(el.style.display).toBe('none');
    });

    it('emailConstitution renders responseJSON message or statusText as message-error and handles missing element', async () => {
      container.innerHTML = `<div id="notifyMessage-constitution" style="display:none;"></div>`;
      mockFetch.mockResolvedValueOnce({
        ok: false,
        json: async () => ({ data: 'No constitution found' }),
      });
      await emailConstitution({ preventDefault: jest.fn() }, 19);

      const el = container.querySelector('#notifyMessage-constitution');
      expect(el.textContent).toBe('No constitution found');
      expect(el.className).toBe('message-error');
      expect(el.style.display).toBe('');

      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Server Error',
        json: async () => { throw new Error('Not JSON'); },
      });
      await emailConstitution(null, 19);
      expect(el.textContent).toBe('Server Error');

      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: 'ok' }) });
      mockFetch.mockResolvedValueOnce({ ok: false, statusText: 'err', json: async () => null });
      await expect(emailConstitution(null, 19)).resolves.not.toThrow();
      await expect(emailConstitution(null, 19)).resolves.not.toThrow();
    });

    it('notifyTeams posts racketmanager_notify_teams and updates match notify message with timed fade', async () => {
      jest.useFakeTimers();
      container.innerHTML = `<div id="notifyMessage-55" style="display:none;"></div>`;
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: { message: 'Teams notified for match 55' } }),
      });

      await notifyTeams(55);

      expect(lastFetchCall().data).toEqual({
        matchId: '55',
        action: 'racketmanager_notify_teams',
        security: 'test-nonce-123',
      });

      const el = container.querySelector('#notifyMessage-55');
      expect(el.textContent).toBe('Teams notified for match 55');
      expect(el.className).toBe('message-success');

      jest.advanceTimersByTime(10400);
      expect(el.style.display).toBe('none');
    });

    it('notifyTeams handles empty message fallback and timed fade', async () => {
      jest.useFakeTimers();
      container.innerHTML = `<div id="notifyMessage-55" style="display:none;"></div>`;
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({}),
      });

      await notifyTeams(55);

      const el = container.querySelector('#notifyMessage-55');
      expect(el.textContent).toBe('');
      expect(el.style.display).toBe('');
      jest.advanceTimersByTime(10400);
      expect(el.style.display).toBe('none');
    });

    it('notifyTeams renders statusText and responseJSON as message-error and handles missing element', async () => {
      container.innerHTML = `<div id="notifyMessage-56" style="display:none;"></div>`;
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Gateway Timeout',
        json: async () => { throw new Error('Not JSON'); },
      });
      await notifyTeams(56);

      const el = container.querySelector('#notifyMessage-56');
      expect(el.textContent).toBe('Gateway Timeout');
      expect(el.className).toBe('message-error');

      mockFetch.mockResolvedValueOnce({
        ok: false,
        json: async () => ({ data: 'Team not ready' }),
      });
      await notifyTeams(56);
      expect(el.textContent).toBe('Team not ready');

      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({ ok: true, json: async () => ({}) });
      mockFetch.mockResolvedValueOnce({ ok: false, statusText: 'err', json: async () => null });
      await expect(notifyTeams(56)).resolves.not.toThrow();
      await expect(notifyTeams(56)).resolves.not.toThrow();
    });
  });

  describe('insertHomeStadium', () => {
    it('sets stadium value into empty location input but preserves existing value', async () => {
      container.innerHTML = `
        <input id="location_1" value="">
        <input id="location_2" value="Existing Stadium">
        <div id="feedback"></div>
      `;

      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'Centre Court' }),
      });
      await insertHomeStadium(101, 1);
      expect(mockFetch).toHaveBeenCalledTimes(1);
      expect(lastFetchCall().data).toEqual({
        team_id: '101',
        action: 'racketmanager_insert_home_stadium',
        security: 'test-nonce-123',
      });
      expect(container.querySelector('#location_1').value).toBe('Centre Court');

      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'Court 2' }),
      });
      await insertHomeStadium(102, 2);
      expect(container.querySelector('#location_2').value).toBe('Existing Stadium');
    });

    it('renders responseJSON message in feedback as message-error on failure', async () => {
      container.innerHTML = `
        <input id="location_1" value="">
        <div id="feedback"></div>
      `;

      mockFetch.mockResolvedValueOnce({
        ok: false,
        json: async () => ({ data: 'No home stadium set' }),
      });
      await insertHomeStadium(101, 1);

      const feedback = container.querySelector('#feedback');
      expect(feedback.innerHTML).toBe('No home stadium set');
      expect(feedback.classList.contains('message-error')).toBe(true);
      expect(container.querySelector('#location_1').value).toBe('');
    });

    it('renders statusText in feedback as message-error when responseJSON is absent', async () => {
      container.innerHTML = `
        <input id="location_1" value="">
        <div id="feedback"></div>
      `;

      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Bad Request',
        json: async () => { throw new Error('Not JSON'); },
      });
      await insertHomeStadium(101, 1);

      const feedback = container.querySelector('#feedback');
      expect(feedback.textContent).toBe('Bad Request');
      expect(feedback.classList.contains('message-error')).toBe(true);
    });
  });

  describe('saveAddPoints', () => {
    const renderDom = (id) => {
      container.innerHTML = `
        <span id="loading_${id}" style="display:none;"></span>
        <div id="feedback_${id}" style="display:none;"></div>
      `;
    };

    it('posts racketmanager_save_add_points, hides loading, and reloads page on success', async () => {
      renderDom(7);
      const reloadPage = jest.fn();
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'Points saved' }),
      });

      await saveAddPoints('3', 7, reloadPage);
      expect(lastFetchCall().data).toEqual({
        action: 'racketmanager_save_add_points',
        security: 'test-nonce-123',
        table_id: '7',
        points: '3',
      });

      expect(reloadPage).toHaveBeenCalledTimes(1);
      expect(container.querySelector('#loading_7').style.display).toBe('none');
    });

    it('does not reload the page when the request fails', async () => {
      renderDom(8);
      const reloadPage = jest.fn();
      mockFetch.mockResolvedValueOnce({
        ok: false,
        json: async () => ({ data: 'Points cannot be negative' }),
      });

      await saveAddPoints('-2', 8, reloadPage);

      expect(reloadPage).not.toHaveBeenCalled();
      expect(container.querySelector('#loading_8').style.display).toBe('none');
    });

    it('renders error message in feedback container on failure', async () => {
      renderDom(8);
      mockFetch.mockResolvedValueOnce({
        ok: false,
        json: async () => ({ data: 'Points cannot be negative' }),
      });

      await saveAddPoints('-2', 8, jest.fn());

      const notify = container.querySelector('#feedback_8');
      expect(notify.textContent).toBe('Points cannot be negative');
      expect(notify.classList.contains('message-error')).toBe(true);
      expect(notify.style.display).toBe('inline-block');
    });

    it('renders statusText when responseJSON is absent and handles missing elements', async () => {
      renderDom(9);
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Bad Request',
        json: async () => { throw new Error('Not JSON'); },
      });

      await saveAddPoints('5', 9, jest.fn());
      const notify = container.querySelector('#feedback_9');
      expect(notify.textContent).toBe('Bad Request');
      expect(notify.classList.contains('message-error')).toBe(true);

      // When DOM elements are completely missing
      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({ ok: true, json: async () => ({}) });
      mockFetch.mockResolvedValueOnce({ ok: false, statusText: 'err', json: async () => null });
      await expect(saveAddPoints('1', 99, jest.fn())).resolves.not.toThrow();
      await expect(saveAddPoints('1', 99, jest.fn())).resolves.not.toThrow();
    });

    it('uses default reloadPage parameter reloading the page on success', async () => {
      renderDom(10);
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'ok' }),
      });
      const consoleErrorSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
      try {
        await expect(saveAddPoints('5', 10)).resolves.not.toThrow();
        expect(consoleErrorSpy).toHaveBeenCalledWith(
          expect.objectContaining({
            message: expect.stringContaining('Not implemented: navigation'),
          }),
        );
      } finally {
        consoleErrorSpy.mockRestore();
      }
    });

    it('uses pluginUrl when RacketManagerAjaxL10n is defined', async () => {
      renderDom(11);
      const origL10n = window.RacketManagerAjaxL10n;
      window.RacketManagerAjaxL10n = { pluginUrl: '/custom-plugin-url/' };
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'ok' }),
      });
      try {
        await saveAddPoints('3', 11, jest.fn());
        expect(mockFetch).toHaveBeenCalled();
      } finally {
        window.RacketManagerAjaxL10n = origL10n;
      }
    });
  });

  describe('collaborator guard when fetch is unavailable', () => {
    it('does nothing across all AJAX methods when fetch is unavailable', async () => {
      delete global.fetch;
      await expect(setTournamentOpenDate()).resolves.not.toThrow();
      await expect(sendFixtures()).resolves.not.toThrow();
      await expect(notifyTournamentEntryOpen(null, 't1')).resolves.not.toThrow();
      await expect(notify_open(null, 'c1', 's1')).resolves.not.toThrow();
      await expect(emailConstitution(null, 'c1')).resolves.not.toThrow();
      await expect(notifyTeams('m1')).resolves.not.toThrow();
      await expect(insertHomeStadium('s1', 0)).resolves.not.toThrow();
      await expect(saveAddPoints('p1', 't1')).resolves.not.toThrow();
    });
  });

  describe('getImportOption branch coverage', () => {
    it('handles players option and unknown option', () => {
      container.innerHTML = `
        <div id="clubs"></div>
        <div id="competitions"></div>
        <div id="events"></div>
        <div id="leagues"></div>
        <div id="seasons"></div>
      `;
      getImportOption('players');
      expect(container.querySelector('#clubs').style.display).toBe('none');
      expect(container.querySelector('#competitions').style.display).toBe('none');
      expect(container.querySelector('#events').style.display).toBe('none');
      expect(container.querySelector('#leagues').style.display).toBe('none');
      expect(container.querySelector('#seasons').style.display).toBe('none');

      // For unknown option, showIds and hideIds are empty, leaves display as is
      expect(() => getImportOption('unknown-option')).not.toThrow();
    });

    it('safely handles missing elements in show/hide lists', () => {
      container.innerHTML = '';
      expect(() => getImportOption('fixtures')).not.toThrow();
      expect(() => getImportOption('players')).not.toThrow();
      expect(() => getImportOption('clubplayers')).not.toThrow();
    });
  });

  describe('setNumMatchDays branch edge cases', () => {
    it('returns early when max_teams or num_match_days elements are missing', () => {
      container.innerHTML = `<input id="max_teams" value="6">`;
      expect(() => setNumMatchDays()).not.toThrow();

      container.innerHTML = `<input id="num_match_days" value="0">`;
      expect(() => setNumMatchDays()).not.toThrow();
    });

    it('handles missing homeAwayTrue element and zero/NaN maxTeams', () => {
      container.innerHTML = `
        <input type="number" id="max_teams" value="0">
        <input type="number" id="num_match_days" value="99">
      `;
      setNumMatchDays();
      expect(container.querySelector('#num_match_days').value).toBe('99');

      container.querySelector('#max_teams').value = 'invalid';
      setNumMatchDays();
      expect(container.querySelector('#num_match_days').value).toBe('99');
    });
  });

  describe('setEndDate branch edge cases', () => {
    it('falls back to 0 when round_length or num_match_days element is missing', () => {
      container.innerHTML = `
        <input type="text" id="competitionType" value="league">
        <input type="date" id="dateStart" value="2026-06-01">
        <input type="date" id="dateEnd" value="">
      `;
      setEndDate();
      expect(container.querySelector('#dateEnd').value).toBe('');
    });
  });

  describe('setEventName branch edge cases', () => {
    it('handles select element with unselected or empty text option', () => {
      container.innerHTML = `
        <input id="event_name" value="">
        <select id="type"></select>
        <select id="age_limit"><option value="open">Open</option></select>
      `;
      setEventName();
      expect(container.querySelector('#event_name').value).toBe('');

      // Selected option with empty text
      container.innerHTML = `
        <input id="event_name" value="">
        <select id="type"><option value="empty" selected></option></select>
        <select id="age_limit"><option value="open">Open</option></select>
      `;
      setEventName();
      expect(container.querySelector('#event_name').value).toBe('');
    });
  });

  describe('setTournamentOpenDate branch edge cases', () => {
    it('handles response without data or without msg', async () => {
      container.innerHTML = `
        <input id="dateOpen" value="">
        <input id="dateClose" value="">
        <input id="dateWithdraw" value="">
        <div id="alert-dates"></div>
        <div id="alert-dates-response"></div>
      `;
      mockFetch.mockResolvedValueOnce({ ok: true, json: async () => ({}) });
      await setTournamentOpenDate();
      expect(container.querySelector('#alert-dates-response').textContent).toBe('');
      expect(container.querySelector('#dateOpen').value).toBe('');

      mockFetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: {} }) });
      await setTournamentOpenDate();
      expect(container.querySelector('#alert-dates-response').textContent).toBe('');
    });
  });

  describe('insertHomeStadium branch edge cases', () => {
    it('handles missing stadiumResponse feedback container in success and error paths', async () => {
      container.innerHTML = `<input id="location_1" value="">`;
      mockFetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: 'Test Stadium' }) });
      await expect(insertHomeStadium(101, 1)).resolves.not.toThrow();
      expect(container.querySelector('#location_1').value).toBe('Test Stadium');

      mockFetch.mockResolvedValueOnce({ ok: false, statusText: 'Error', json: async () => null });
      await expect(insertHomeStadium(102, 2)).resolves.not.toThrow();
    });
  });

  describe('setMatchDate and setMatchDayPopUp skip and missing element branches', () => {
    it('skips populating rows when i is not 0 or mode is not add', () => {
      container.innerHTML = `
        <input id="myDatePicker[0]" value="2026-06-01">
        <input id="myDatePicker[1]" value="">
        <input id="match_day_0" value="Monday">
        <input id="match_day_1" value="">
      `;
      // When i !== 0
      setMatchDate('2026-06-01', 1, 3, 'add');
      expect(document.getElementById('myDatePicker[1]').value).toBe('');

      setMatchDayPopUp('Tuesday', 1, 3, 'add');
      expect(document.getElementById('match_day_1').value).toBe('');

      // When mode !== 'add'
      setMatchDate('2026-06-01', 0, 3, 'edit');
      expect(document.getElementById('myDatePicker[1]').value).toBe('');

      setMatchDayPopUp('Tuesday', 0, 3, 'edit');
      expect(document.getElementById('match_day_1').value).toBe('');
    });

    it('handles missing row inputs in loop for setMatchDate and setMatchDayPopUp', () => {
      container.innerHTML = `
        <input id="myDatePicker[0]" value="2026-06-01">
        <input id="myDatePicker[2]" value="">
        <input id="match_day_0" value="Day 1">
        <input id="match_day_2" value="">
      `;
      expect(() => setMatchDate('2026-06-01', 0, 3, 'add')).not.toThrow();
      expect(document.getElementById('myDatePicker[2]').value).toBe('2026-06-01');

      expect(() => setMatchDayPopUp('Day 1', 0, 3, 'add')).not.toThrow();
      expect(document.getElementById('match_day_2').value).toBe('Day 1');
    });
  });
});
