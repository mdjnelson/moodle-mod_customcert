// This file is part of Moodle - http://moodle.org/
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
 * AMD module used when rearranging a custom certificate.
 *
 * @module     mod_customcert/rearrange-area
 * @copyright  2016 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['jquery',
        'core/yui',
        'core/fragment',
        'mod_customcert/dialogue',
        'core/notification',
        'core/str',
        'core/templates',
        'core/ajax',
        'core_form/changechecker',
], function(
    $,
    Y,
    fragment,
    Dialogue,
    notification,
    str,
    template,
    ajax,
    FormChangeChecker
) {
    /**
     * RearrangeArea class.
     *
     * @param {String} selector The rearrange PDF selector
     */
    var RearrangeArea = function(selector) {
        this._node = $(selector);
        // Requested now, as it cannot be fetched once the server cannot be reached.
        this._connectionString = str.get_string('serverconnection', 'error');
        this._setEvents();
    };

    /**
     * Starts a request. An exception while starting it is treated like a failed request.
     *
     * @param {Function} request Starts the request and returns its promise.
     * @returns {Promise}
     */
    var startRequest = function(request) {
        try {
            return request();
        } catch (error) {
            return $.Deferred().reject(error).promise();
        }
    };

    RearrangeArea.prototype.CUSTOMCERT_REF_POINT_TOPLEFT = 0;
    RearrangeArea.prototype.CUSTOMCERT_REF_POINT_TOPCENTER = 1;
    RearrangeArea.prototype.CUSTOMCERT_REF_POINT_TOPRIGHT = 2;
    RearrangeArea.prototype.PIXELSINMM = 3.779527559055;

    RearrangeArea.prototype._setEvents = function() {
        this._node.on('click', '.element', this._editElement.bind(this));
    };

    RearrangeArea.prototype._editElement = function(event) {
        var elementid = event.currentTarget.id.substr(8);
        var contextid = this._node.attr('data-contextid');
        var templateid = this._node.attr('data-templateid');
        var params = {
            'elementid': elementid,
            'templateid': templateid
        };

        fragment.loadFragment('mod_customcert', 'editelement', contextid, params).done(function(html, js) {
            str.get_string('editelement', 'mod_customcert').done(function(title) {
                Y.use('moodle-core-formchangechecker', function() {
                    new Dialogue(
                        title,
                        '<div id=\'elementcontent\'></div>',
                        this._editElementDialogueConfig.bind(this, elementid, html, js),
                        undefined,
                        true
                    );
                }.bind(this));
            }.bind(this));
        }.bind(this)).fail(this._showError.bind(this));
    };

    RearrangeArea.prototype._editElementDialogueConfig = function(elementid, html, js, popup) {
        // Place the content in the dialogue.
        template.replaceNode('#elementcontent', html, js);

        // We may have dragged the element changing it's position.
        // Ensure the form has the current up-to-date location.
        this._setPositionInForm(elementid);

        // Add events for when we save, close and cancel the page.
        var body = $(popup.getContent());
        var busy = false;
        // Requested up front, so the retry button is available as soon as a reload fails.
        var retryString = str.get_string('retry', 'core');

        // While a save or reload is pending, the form cannot be changed and the dialogue cannot be closed.
        var setBusy = function(state) {
            busy = state;
            body.prop('inert', state).attr('aria-busy', state ? 'true' : 'false');
        };
        popup.yuiDialogue.on('visibleChange', function(e) {
            if (busy && !e.newVal) {
                e.preventDefault();
                // Hiding the dialogue has already released the scroll lock, so lock it again as the dialogue does.
                popup.yuiDialogue.lockScroll.updateScrollLock(popup.yuiDialogue.shouldResizeFullscreen());
            }
        });
        // Remove the dialogue however it is closed, so a hidden form is not left behind to be found by later lookups.
        popup.yuiDialogue.after('visibleChange', function(e) {
            if (!e.newVal) {
                popup.yuiDialogue.destroy();
            }
        });

        // Reloads the form from the saved state, which includes any uploaded files.
        var reload = function() {
            // The form is about to be replaced, so stop it being tracked.
            try {
                FormChangeChecker.unWatchForm(body.find('#editelementform')[0]);
            } catch (error) {
                // Ignored.
            }
            this._reloadEditForm(elementid, popup, retryString).always(function() {
                setBusy(false);
                this._focusFirstControl(popup, body);
            }.bind(this)).fail(this._showError.bind(this));
        }.bind(this);

        body.on('click', '#id_savechanges, #id_saveandcontinue', function(e) {
            e.preventDefault();
            if (busy) {
                return;
            }
            var button = $(e.currentTarget);
            var continueEditing = button.attr('id') === 'id_saveandcontinue';
            // Read the submitted values now, as the form is replaced when we continue editing.
            var saved = this._getSavedValues(body);
            setBusy(true);
            // Save the data.
            startRequest(function() {
                return this._saveElement(elementid);
            }.bind(this)).done(function() {
                // Do not want to ask the user if they wish to stay on page after saving. This is best effort, as the
                // element is saved and the dialogue must carry on even if it fails.
                try {
                    FormChangeChecker.resetAllFormDirtyStates();
                } catch (error) {
                    // Ignored.
                }
                // The element is saved, so carry on even if it could not be redrawn.
                this._updateElement(elementid, saved).always(function() {
                    if (continueEditing) {
                        reload();
                    } else {
                        setBusy(false);
                        popup.close();
                    }
                });
            }.bind(this)).fail(function(error) {
                setBusy(false);
                button.trigger('focus');
                this._showError(error);
            }.bind(this));
        }.bind(this));

        // The save has already happened, so a failed reload leaves the dialogue open to be retried.
        body.on('click', '[data-action="retry"]', function(e) {
            e.preventDefault();
            if (!busy) {
                setBusy(true);
                reload();
            }
        });

        body.on('click', '#id_cancel', function(e) {
            popup.close();
            e.preventDefault();
        });
    };

    /**
     * Shows a failed request. A request that does not reach the server is rejected with a plain, often empty, string,
     * which the exception dialogue shows as a blank message.
     *
     * @param {Object|String} error The rejection value.
     */
    RearrangeArea.prototype._showError = function(error) {
        if (error && typeof error === 'object') {
            notification.exception(error);
            return;
        }
        this._connectionString.done(function(message) {
            notification.exception(new Error(error ? message + ' (' + error + ')' : message));
        });
    };

    RearrangeArea.prototype._focusFirstControl = function(popup, body) {
        var control = body.find('input:not([type="hidden"]), select, textarea, button, a[href]')
            .not(':disabled').filter(':visible').first();
        if (control.length) {
            control.trigger('focus');
        } else {
            popup.yuiDialogue.applyAndTrapFocus();
        }
    };

    RearrangeArea.prototype._getSavedValues = function(body) {
        // The server stores these as integers, the way PHP casts them (a blank field is 0).
        var toInt = function(value) {
            var number = Math.trunc(parseFloat(value));
            return isFinite(number) ? number : 0;
        };
        var refpoint = body.find('#id_refpoint');
        var posx = body.find('#id_posx');
        var posy = body.find('#id_posy');

        return {
            refpoint: refpoint.length ? toInt(refpoint.val()) : null,
            posx: posx.length && posy.length ? toInt(posx.val()) : null,
            posy: posx.length && posy.length ? toInt(posy.val()) : null
        };
    };

    RearrangeArea.prototype._updateElement = function(elementid, saved) {
        return startRequest(function() {
            return this._getElementHTML(elementid);
        }.bind(this)).then(function(html) {
            this._applyElement(elementid, saved, html);
        }.bind(this)).then(null, function(error) {
            // The element is saved even though its preview could not be shown, so still move it to what was saved.
            try {
                this._applyElement(elementid, saved);
            } finally {
                this._showError(error);
            }
        }.bind(this));
    };

    RearrangeArea.prototype._applyElement = function(elementid, saved, html) {
        var elementNode = this._node.find('#element-' + elementid);
        if (html !== undefined) {
            elementNode.empty().append(html);
        }
        // Update the ref point, unless the form has no such field.
        if (saved.refpoint !== null) {
            var refpointClass = '';
            if (saved.refpoint == this.CUSTOMCERT_REF_POINT_TOPLEFT) {
                refpointClass = 'refpoint-left';
            } else if (saved.refpoint == this.CUSTOMCERT_REF_POINT_TOPCENTER) {
                refpointClass = 'refpoint-center';
            } else if (saved.refpoint == this.CUSTOMCERT_REF_POINT_TOPRIGHT) {
                refpointClass = 'refpoint-right';
            }
            elementNode.removeClass();
            elementNode.addClass('element ' + refpointClass);
            elementNode.attr('data-refpoint', saved.refpoint);
        }
        // Move the element, using the saved values. Nothing moves if the position was not part of the form.
        Y.M.mod_customcert.rearrange.instance.updateelement(elementid, saved.posx, saved.posy, saved.refpoint);
    };

    RearrangeArea.prototype._reloadEditForm = function(elementid, popup, retryString) {
        var body = $(popup.getContent());
        var params = {
            'elementid': elementid,
            'templateid': this._node.attr('data-templateid')
        };

        return startRequest(function() {
            return fragment.loadFragment('mod_customcert', 'editelement', this._node.attr('data-contextid'), params);
        }.bind(this))
            .then(function(html, js) {
                // The saved element is shown as is, including its coordinates.
                return template.replaceNodeContents(body, html, js);
            })
            .fail(function() {
                // Remove the stale form, so the saved draft cannot be submitted again, and offer a retry.
                var button = $('<button type="button" class="btn btn-secondary" data-action="retry">Retry</button>');
                body.empty().append(button);
                retryString.done(function(retry) {
                    button.text(retry);
                });
            });
    };

    RearrangeArea.prototype._setPositionInForm = function(elementid) {
        var posxelement = $('#editelementform #id_posx');
        var posyelement = $('#editelementform #id_posy');

        if (posxelement.length && posyelement.length) {
            var element = Y.one('#element-' + elementid);
            var posx = element.getX() - Y.one('#pdf').getX();
            var posy = element.getY() - Y.one('#pdf').getY();
            var refpoint = parseInt(element.getData('refpoint'));
            var nodewidth = parseFloat(element.getComputedStyle('width'));

            switch (refpoint) {
                case this.CUSTOMCERT_REF_POINT_TOPCENTER:
                    posx += nodewidth / 2;
                    break;
                case this.CUSTOMCERT_REF_POINT_TOPRIGHT:
                    posx += nodewidth;
                    break;
            }

            posx = Math.round(parseFloat(posx / this.PIXELSINMM));
            posy = Math.round(parseFloat(posy / this.PIXELSINMM));

            posxelement.val(posx);
            posyelement.val(posy);
        }
    };

    RearrangeArea.prototype._getElementHTML = function(elementid) {
        // Get the variables we need.
        var templateid = this._node.attr('data-templateid');

        // Call the web service to get the updated element.
        var promises = ajax.call([{
            methodname: 'mod_customcert_get_element_html',
            args: {
                templateid: templateid,
                elementid: elementid
            }
        }]);

        // Return the promise.
        return promises[0];
    };

    RearrangeArea.prototype._saveElement = function(elementid) {
        // Get the variables we need.
        var templateid = this._node.attr('data-templateid');
        var inputs = $('#editelementform').serializeArray();

        // Call the web service to save the element.
        var promises = ajax.call([{
            methodname: 'mod_customcert_save_element',
            args: {
                templateid: templateid,
                elementid: elementid,
                values: inputs
            }
        }]);

        // Return the promise.
        return promises[0];
    };

    return {
        init: function(selector) {
            new RearrangeArea(selector);
        }
    };
});
