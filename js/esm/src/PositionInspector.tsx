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
 * Inline X/Y position inspector for the selected certificate element.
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
import {REF_POINT_TOPCENTER, REF_POINT_TOPRIGHT} from './constants';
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
    /** Whether the inputs are disabled. */
    disabled?: boolean;
    /** Called with a requested whole-mm position. */
    onChange: (posx: number, posy: number) => void;
    /** Called when a typed value is rejected. */
    onInvalid: () => void;
    /** Called when typed values that differ from the current position are, or stop being, pending. */
    onPendingChange?: (pending: boolean) => void;
};

type Axis = 'x' | 'y';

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
    disabled = false,
    onChange,
    onInvalid,
    onPendingChange,
}: PositionInspectorProps) {
    const [drafts, setDrafts] = useState<Record<Axis, string | null>>({x: null, y: null});
    const inputReferences = useRef<Record<Axis, HTMLInputElement | null>>({x: null, y: null});
    const [shownPosition, setShownPosition] = useState(position);
    const noSelection = position === null;
    // Set while a value typed here is being applied, so the move it causes keeps the other field's draft.
    const [committing, setCommitting] = useState(false);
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
        topleft: 'Measured in mm from the top-left corner of the page to the top-left corner of the element.',
        topcenter: 'Measured in mm from the top-left corner of the page to the centre of the top edge of the element.',
        topright: 'Measured in mm from the top-left corner of the page to the top-right corner of the element.',
        constrained: 'The position was limited to keep the element within the page margins.',
        invalid: 'Enter a whole number of millimetres.',
        outofbounds: 'This element extends beyond the page margins.',
        noselection: 'Select an element to set its position.',
    });
    const headingId = useId();
    const xId = useId();
    const yId = useId();
    const refpointId = useId();
    const feedbackId = useId();

    useEffect(() => {
        let cancelled = false;
        getStrings([
            {key: 'position', component: 'mod_customcert'},
            {key: 'positionxmm', component: 'mod_customcert'},
            {key: 'positionymm', component: 'mod_customcert'},
            {key: 'positionreftopleft', component: 'mod_customcert'},
            {key: 'positionreftopcenter', component: 'mod_customcert'},
            {key: 'positionreftopright', component: 'mod_customcert'},
            {key: 'positionconstrained', component: 'mod_customcert'},
            {key: 'positioninvalid', component: 'mod_customcert'},
            {key: 'positionoutofbounds', component: 'mod_customcert'},
            {key: 'positionnoselection', component: 'mod_customcert'},
        ]).then(([heading, x, y, topleft, topcenter, topright, constrained, invalid, outofbounds, noselection]) => {
            if (!cancelled) {
                setLabels({
                    heading,
                    x,
                    y,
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

    let refpointLabel = labels.topleft;
    if (noSelection) {
        refpointLabel = labels.noselection;
    } else if (refpoint === REF_POINT_TOPCENTER) {
        refpointLabel = labels.topcenter;
    } else if (refpoint === REF_POINT_TOPRIGHT) {
        refpointLabel = labels.topright;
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
                className='form-control form-control-sm'
                data-axis={axis}
                value={drafts[axis] ?? (value === undefined ? '' : String(value))}
                disabled={disabled || noSelection}
                aria-invalid={feedback === 'invalid' && isInvalid(axis) ? true : undefined}
                aria-describedby={`${refpointId} ${feedbackId}`}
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
            <h5 id={headingId} className='h6 rearrange-position-heading'>{labels.heading}</h5>
            <div className='rearrange-position-fields'>
                {field('x', xId, labels.x, position?.posx)}
                {field('y', yId, labels.y, position?.posy)}
            </div>
            <p id={refpointId} className='rearrange-position-refpoint small text-body-secondary'>{refpointLabel}</p>
            <p
                id={feedbackId}
                className={[
                    'rearrange-position-feedback',
                    'small',
                    'mb-0',
                    feedback === 'invalid' ? 'text-danger' : 'text-warning-emphasis',
                ].join(' ')}
                role='status'
            >
                {message}
            </p>
        </section>
    );
}
