/**
 * @jest-environment jsdom
 */

import { initializeTooltips } from '../../../../src/js/features/ui/tooltips.js';

describe('features/ui/tooltips', () => {
    let tooltipInstances;
    let TooltipMock;

    beforeEach(() => {
        document.body.innerHTML = '';
        tooltipInstances = [];

        TooltipMock = jest.fn(function (el) {
            this.el = el;
            this.dispose = jest.fn();
            tooltipInstances.push(this);
        });
        TooltipMock.getInstance = jest.fn((el) => {
            return tooltipInstances.find((inst) => inst.el === el) || null;
        });

        global.bootstrap = {
            Tooltip: TooltipMock,
        };
    });

    afterEach(() => {
        delete global.bootstrap;
        document.body.innerHTML = '';
        jest.restoreAllMocks();
    });

    test('does nothing when bootstrap or bootstrap.Tooltip is undefined', () => {
        delete global.bootstrap;
        document.body.innerHTML = '<button data-bs-toggle="tooltip" title="Hint"></button>';

        const res = initializeTooltips();
        expect(res).toEqual([]);
    });

    test('initializes tooltips for all matching elements with new bootstrap.Tooltip(el)', () => {
        document.body.innerHTML = `
            <button id="btn1" data-bs-toggle="tooltip" title="Tip 1"></button>
            <a id="link1" data-bs-toggle="tooltip" title="Tip 2"></a>
            <div id="noTip">No tooltip</div>
        `;

        const instances = initializeTooltips();

        expect(TooltipMock).toHaveBeenCalledTimes(2);
        expect(TooltipMock).toHaveBeenCalledWith(document.getElementById('btn1'));
        expect(TooltipMock).toHaveBeenCalledWith(document.getElementById('link1'));
        expect(instances.length).toBe(2);
    });

    test('disposes existing tooltip instance before re-initializing', () => {
        document.body.innerHTML = '<button id="btn1" data-bs-toggle="tooltip" title="Tip 1"></button>';

        const firstRun = initializeTooltips();
        expect(TooltipMock).toHaveBeenCalledTimes(1);
        const firstInstance = firstRun[0];

        const secondRun = initializeTooltips();
        expect(firstInstance.dispose).toHaveBeenCalledTimes(1);
        expect(TooltipMock).toHaveBeenCalledTimes(2);
        expect(secondRun.length).toBe(1);
    });

    test('accepts a custom root element for scoped initialization', () => {
        document.body.innerHTML = `
            <div id="containerA">
                <button data-bs-toggle="tooltip" title="A"></button>
            </div>
            <div id="containerB">
                <button data-bs-toggle="tooltip" title="B"></button>
            </div>
        `;

        const containerA = document.getElementById('containerA');
        const instances = initializeTooltips(containerA);

        expect(TooltipMock).toHaveBeenCalledTimes(1);
        expect(instances.length).toBe(1);
    });
});
