// This file is part of the customcert module for Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Position inspector for the selected certificate element: its name, X/Y coordinates, reference point and
 * the Edit element action.
 *
 * It stays on screen with disabled fields while nothing is selected, so the layout does not change on selection.
 *
 * @module     mod_customcert/PositionInspector
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    useEffect,
    useId,
    useImperativeHandle,
    useRef,
    useState,
    type KeyboardEvent as ReactKeyboardEvent,
    type Ref,
} from 'react';
import {
    KEYBOARD_NUDGE_MM,
    KEYBOARD_NUDGE_MM_LARGE,
    REF_POINT_TOPCENTER,
    REF_POINT_TOPRIGHT,
} from './constants';
import type {PositionMm} from './position';
import {getStrings} from '@moodle/lms/core/stringUtils';

/** Feedback about the last attempted position change. */
export type PositionFeedback = 'constrained' | 'invalid' | null;

/** Lets the editor apply typed values that have not been confirmed yet before it saves or edits. */
export type PositionInspectorHandle = {
    /**
     * Take the unconfirmed typed position, if any. A rejected value is reported and focused instead.
     *
     * @returns The typed position, 'invalid' when a typed value is not a whole number, or null when nothing is pending.
     */
    commitPending: () => PositionMm | 'invalid' | null;
};

export type PositionInspectorProps = {
    /** Handle for applying unconfirmed typed values. */
    ref?: Ref<PositionInspectorHandle>;
    /** Current (or live, while dragging) position in mm, or null when no element is selected. */
    position: PositionMm | null;
    /** Reference point of the element. */
    refpoint: number;
    /** Whether the element currently extends beyond the usable page area. */
    outOfBounds: boolean;
    /** Feedback about the last attempted change. */
    feedback: PositionFeedback;
    /** Name of the selected element, or null when no element is selected. */
    name: string | null;
    /** Id of the selection announcement, which lives outside the inspector so it stays mounted as the selection changes. */
    statusId: string;
    /** Id of the selected element, so typed values are dropped when another element is selected. */
    elementId: number | null;
    /** Whether the Edit element action is disabled, as when positions are being saved. */
    disabled?: boolean;
    /** Called when the Edit element action is used. */
    onEdit: () => void;
    /** Called with a requested whole-mm position. */
    onChange: (posx: number, posy: number) => void;
    /** Called when a typed value is rejected. */
    onInvalid: () => void;
    /** Called when typed values that differ from the current position are, or stop being, pending. */
    onPendingChange?: (pending: boolean) => void;
};

type Axis = 'x' | 'y';

/**
 * Small page diagram marking where the reference point is on the top edge of the element.
 *
 * It shows the physical left, centre or right of the page, as the PDF measures it, so it is not mirrored
 * in right-to-left languages. The name beside it carries the meaning.
 *
 * @param props Component props.
 * @param props.refpoint Reference point of the element.
 * @param props.hidden Whether the diagram is invisible, keeping its space.
 * @returns Diagram node.
 */
function RefpointIcon({refpoint, hidden}: {refpoint: number; hidden: boolean}) {
    let pointX = 3;
    let boxX = 3;
    if (refpoint === REF_POINT_TOPCENTER) {
        pointX = 12;
        boxX = 7.5;
    } else if (refpoint === REF_POINT_TOPRIGHT) {
        pointX = 21;
        boxX = 12;
    }

    return (
        <svg
            className={`rearrange-refpoint-icon${hidden ? ' is-hidden' : ''}`}
            viewBox='0 0 24 16'
            aria-hidden='true'
            focusable='false'
        >
            <rect className='rearrange-refpoint-page' x='0.5' y='0.5' width='23' height='15' />
            <rect className='rearrange-refpoint-box' x={boxX} y='3' width='9' height='6' />
            <circle className='rearrange-refpoint-dot' cx={pointX} cy='3' r='2' />
        </svg>
    );
}

const WHOLE_NUMBER = /^-?\d+$/u;

/**
 * Editable integer-mm X/Y coordinates for the selected element.
 *
 * Typed values are committed on Enter or when the field loses focus; Escape restores the current value.
 * A rejected value stays in its field, marked invalid, until it is corrected or discarded.
 *
 * @param props Component props.
 * @returns Inspector node.
 */
export default function PositionInspector({
    ref,
    position,
    refpoint,
    outOfBounds,
    feedback,
    name,
    statusId,
    elementId,
    disabled = false,
    onEdit,
    onChange,
    onInvalid,
    onPendingChange,
}: PositionInspectorProps) {
    const [drafts, setDrafts] = useState<Record<Axis, string | null>>({x: null, y: null});
    const inputReferences = useRef<Record<Axis, HTMLInputElement | null>>({x: null, y: null});
    const [shownPosition, setShownPosition] = useState(position);
    const [shownElementId, setShownElementId] = useState(elementId);
    const noSelection = position === null;
    // Set while a value typed here is being applied, so the move it causes keeps the other field's draft.
    const [committing, setCommitting] = useState(false);
    // Another element was selected: unconfirmed typing belongs to the previous one.
    if (shownElementId !== elementId) {
        setShownElementId(elementId);
        setDrafts({x: null, y: null});
    }

    // A drag or nudge moved the element: discard unconfirmed typing so the live values show and a
    // later blur cannot overwrite the move.
    if (shownPosition?.posx !== position?.posx || shownPosition?.posy !== position?.posy) {
        setShownPosition(position);
        if (!committing) {
            setDrafts({x: null, y: null});
        }
    }

    useEffect(() => {
        if (committing) {
            setCommitting(false);
        }
    }, [committing]);

    const [labels, setLabels] = useState({
        heading: 'Position',
        x: 'X (mm)',
        y: 'Y (mm)',
        measured: 'X and Y are measured in mm from the top-left corner of the page to the reference point.',
        topleft: 'Measured in mm from the top-left corner of the page to the top-left corner of the element.',
        topcenter: 'Measured in mm from the top-left corner of the page to the centre of the top edge of the element.',
        topright: 'Measured in mm from the top-left corner of the page to the top-right corner of the element.',
        constrained: 'The position was limited to keep the element within the page margins.',
        invalid: 'Enter a whole number of millimetres.',
        outofbounds: 'This element extends beyond the page margins.',
        noselection: 'Select an element to set its position.',
    });
    const [panelLabels, setPanelLabels] = useState({
        refpoint: 'Reference point',
        pointtopleft: 'Top left',
        pointtopcenter: 'Top centre',
        pointtopright: 'Top right',
        edit: 'Edit element',
        nudge: `Arrow keys: move ${KEYBOARD_NUDGE_MM} mm`,
        nudgelarge: `Shift + arrow keys: move ${KEYBOARD_NUDGE_MM_LARGE} mm`,
    });
    const headingId = useId();
    const xId = useId();
    const yId = useId();
    const measuredId = useId();
    const refpointHelpId = useId();
    const feedbackId = useId();

    useEffect(() => {
        let cancelled = false;
        getStrings([
            {key: 'position', component: 'mod_customcert'},
            {key: 'positionxmm', component: 'mod_customcert'},
            {key: 'positionymm', component: 'mod_customcert'},
            {key: 'positionmeasured', component: 'mod_customcert'},
            {key: 'positionreftopleft', component: 'mod_customcert'},
            {key: 'positionreftopcenter', component: 'mod_customcert'},
            {key: 'positionreftopright', component: 'mod_customcert'},
            {key: 'positionconstrained', component: 'mod_customcert'},
            {key: 'positioninvalid', component: 'mod_customcert'},
            {key: 'positionoutofbounds', component: 'mod_customcert'},
            {key: 'positionnoselection', component: 'mod_customcert'},
        ]).then(([heading, x, y, measured, topleft, topcenter, topright, constrained, invalid, outofbounds, noselection]) => {
            if (!cancelled) {
                setLabels({
                    heading,
                    x,
                    y,
                    measured,
                    topleft,
                    topcenter,
                    topright,
                    constrained,
                    invalid,
                    outofbounds,
                    noselection,
                });
            }

            return undefined;
        }).catch(() => {
            // Keep the English fallback labels.
        });

        return () => {
            cancelled = true;
        };
    }, []);

    useEffect(() => {
        let cancelled = false;
        getStrings([
            {key: 'positionrefpoint', component: 'mod_customcert'},
            {key: 'positionpointtopleft', component: 'mod_customcert'},
            {key: 'positionpointtopcenter', component: 'mod_customcert'},
            {key: 'positionpointtopright', component: 'mod_customcert'},
            {key: 'editelement', component: 'mod_customcert'},
            {key: 'positionhintnudge', component: 'mod_customcert', param: KEYBOARD_NUDGE_MM},
            {key: 'positionhintnudgelarge', component: 'mod_customcert', param: KEYBOARD_NUDGE_MM_LARGE},
        ]).then(([refpointLabel, pointtopleft, pointtopcenter, pointtopright, edit, nudge, nudgelarge]) => {
            if (!cancelled) {
                setPanelLabels({
                    refpoint: refpointLabel,
                    pointtopleft,
                    pointtopcenter,
                    pointtopright,
                    edit,
                    nudge,
                    nudgelarge,
                });
            }

            return undefined;
        }).catch(() => {
            // Keep the English fallback labels.
        });

        return () => {
            cancelled = true;
        };
    }, []);

    const pending = (['x', 'y'] as const).some(axis => {
        const draft = drafts[axis];

        return draft !== null && draft.trim() !== String(axis === 'x' ? position?.posx : position?.posy);
    });

    useEffect(() => {
        onPendingChange?.(pending);

        return () => {
            onPendingChange?.(false);
        };
    }, [onPendingChange, pending]);

    const isInvalid = (axis: Axis) => drafts[axis] !== null && !WHOLE_NUMBER.test((drafts[axis] ?? '').trim());

    useImperativeHandle(ref, () => ({
        commitPending() {
            if (drafts.x === null && drafts.y === null) {
                return null;
            }

            const invalidAxis = (['x', 'y'] as const).find(axis => isInvalid(axis));
            if (invalidAxis !== undefined) {
                onInvalid();
                inputReferences.current[invalidAxis]?.focus();

                return 'invalid';
            }

            setDrafts({x: null, y: null});

            return {
                posx: drafts.x === null ? position?.posx ?? 0 : Number(drafts.x.trim()),
                posy: drafts.y === null ? position?.posy ?? 0 : Number(drafts.y.trim()),
            };
        },
    }));

    const commit = (axis: Axis) => {
        const draft = drafts[axis];
        if (draft === null) {
            return;
        }

        if (isInvalid(axis)) {
            onInvalid();

            return;
        }

        setDrafts(current => ({...current, [axis]: null}));
        setCommitting(true);
        // Report unchanged values too, so a rejected entry corrected back to the current value clears the error.
        const value = Number(draft.trim());
        onChange(axis === 'x' ? value : position?.posx ?? 0, axis === 'y' ? value : position?.posy ?? 0);
        // The other field's rejected value stays pending, so keep reporting it.
        if (isInvalid(axis === 'x' ? 'y' : 'x')) {
            onInvalid();
        }
    };

    const handleKeyDown = (axis: Axis, event: ReactKeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            commit(axis);
        } else if (event.key === 'Escape' && drafts[axis] !== null) {
            event.preventDefault();
            setDrafts(current => ({...current, [axis]: null}));
            // Discarding the only rejected value clears the error without moving the element.
            const other = axis === 'x' ? 'y' : 'x';
            if (feedback === 'invalid' && !isInvalid(other)) {
                onChange(position?.posx ?? 0, position?.posy ?? 0);
            }
        }
    };

    // The compact name is shown; the full explanation is help text for the fields and a tooltip.
    let refpointName = panelLabels.pointtopleft;
    let refpointHelp = labels.topleft;
    if (refpoint === REF_POINT_TOPCENTER) {
        refpointName = panelLabels.pointtopcenter;
        refpointHelp = labels.topcenter;
    } else if (refpoint === REF_POINT_TOPRIGHT) {
        refpointName = panelLabels.pointtopright;
        refpointHelp = labels.topright;
    }

    let message = '';
    if (feedback === 'invalid') {
        message = labels.invalid;
    } else if (feedback === 'constrained') {
        message = labels.constrained;
    } else if (outOfBounds) {
        message = labels.outofbounds;
    }

    const field = (axis: Axis, id: string, label: string, value: number | undefined) => (
        <div className='rearrange-position-field'>
            <label htmlFor={id} className='form-label small mb-1'>{label}</label>
            <input
                ref={node => {
                    inputReferences.current[axis] = node;
                }}
                id={id}
                type='number'
                inputMode='numeric'
                step={1}
                className={`form-control form-control-sm${feedback === 'invalid' && isInvalid(axis) ? ' is-invalid' : ''}`}
                data-axis={axis}
                value={drafts[axis] ?? (value === undefined ? '' : String(value))}
                disabled={noSelection}
                aria-invalid={feedback === 'invalid' && isInvalid(axis) ? true : undefined}
                aria-describedby={`${measuredId} ${refpointHelpId} ${feedbackId}`}
                onChange={event => {
                    const {value: draft} = event.target;
                    setDrafts(current => ({...current, [axis]: draft}));
                }}
                onBlur={() => {
                    commit(axis);
                }}
                onKeyDown={event => {
                    handleKeyDown(axis, event);
                }}
            />
        </div>
    );

    return (
        <section className='rearrange-position-inspector' aria-labelledby={headingId}>
            <div className='rearrange-panel-header'>
                <h4 id={headingId} className='rearrange-panel-heading'>{labels.heading}</h4>
            </div>
            <p className={`rearrange-position-name${noSelection ? ' text-body-secondary' : ''}`} title={name ?? undefined}>
                {name ?? labels.noselection}
            </p>
            <div className='rearrange-position-fields'>
                {field('x', xId, labels.x, position?.posx)}
                {field('y', yId, labels.y, position?.posy)}
            </div>
            <p id={measuredId} className='rearrange-position-measured small text-body-secondary'>{labels.measured}</p>
            <p className='rearrange-position-refpoint small'>
                <RefpointIcon refpoint={refpoint} hidden={noSelection} />
                <span className='rearrange-position-refpoint-text'>
                    <span className='text-body-secondary'>{panelLabels.refpoint}</span>
                    <span className='rearrange-position-refpoint-name' title={noSelection ? undefined : refpointHelp}>
                        {noSelection ? '\u{2013}' : refpointName}
                    </span>
                    <span id={refpointHelpId} className='visually-hidden'>{noSelection ? '' : refpointHelp}</span>
                </span>
            </p>
            {/* Disabled while nothing is selected, like the fields, so the panel keeps its size. */}
            <button
                type='button'
                className='btn btn-outline-secondary btn-sm rearrange-position-edit editelementbtn'
                onClick={onEdit}
                disabled={disabled || noSelection}
                aria-describedby={statusId}
            >
                {panelLabels.edit}
            </button>
            <p className='rearrange-position-hint small text-body-secondary'>
                <span>{panelLabels.nudge}</span>
                <span>{panelLabels.nudgelarge}</span>
            </p>
            <p
                id={feedbackId}
                className={[
                    'rearrange-position-feedback',
                    'small',
                    feedback === 'invalid' ? 'text-danger' : 'text-warning-emphasis',
                ].join(' ')}
                role='status'
            >
                {message}
            </p>
        </section>
    );
}
