<?php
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
 * Strings for component 'customcertelement_expiry', language 'en'.
 *
 * @package    customcertelement_expiry
 * @copyright  2024 Leon Stringer <leon.stringer@ntlworld.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['awarddate'] = 'Certificate awarded';
$string['completiondate'] = 'Completion date';
$string['courseenddate'] = 'Course end date';
$string['coursegradedate'] = 'Course grade date';
$string['coursestartdate'] = 'Course start date';
$string['currentdate'] = 'Current date';
$string['dateformat'] = 'Date format';
$string['dateformat_help'] = 'This is the format of the date that will be displayed';
$string['dateitem'] = 'Date item';
$string['dateitem_help'] = 'This will be the date that is printed on the certificate';
$string['enrolmentenddate'] = 'Enrolment end date';
$string['enrolmentstartdate'] = 'Enrolment start date';
$string['errorimportinterval'] = 'The expiry element was not imported because its custom interval is missing or invalid. {$a}';
$string['errorimportstartfrom'] = 'The expiry element was not imported because its start date is an activity or grade item, which cannot be imported. Add the element again and select the start date.';
$string['errorinvalidinterval'] = 'Enter a whole number between 1 and {$a}.';
$string['errorinvalidunit'] = 'Select a valid unit.';
$string['expireson'] = 'Expires on';
$string['expirydatecustom'] = 'Expiry date (custom interval)';
$string['expirydatefive'] = 'Expiry date (5 years)';
$string['expirydatefour'] = 'Expiry date (4 years)';
$string['expirydateone'] = 'Expiry date (1 year)';
$string['expirydatethree'] = 'Expiry date (3 years)';
$string['expirydatetwo'] = 'Expiry date (2 years)';
$string['intervalunit'] = 'Interval unit';
$string['intervalvalue'] = 'Interval length';
$string['issueddate'] = 'Issued date';
$string['pluginname'] = 'Expiry';
$string['privacy:metadata'] = 'The Expiry plugin does not store any personal data.';
$string['startfrom'] = 'Start date';
$string['startfrom_help'] = 'Date when the expiry date should be calculated from. The other options use the same dates as the Date element. If the date is not available for a user, no expiry date is shown. The verification page and reports use the date as it is now, so they can differ from a stored copy of the certificate if the date changes later. The verification page shows the expiry date, so when the certificate can be verified by anyone, the expiry date, and so the date it is calculated from, is visible to anyone with the verification code.';
$string['startfromunavailable'] = 'Unavailable date (select another)';
$string['unitdays'] = 'Days';
$string['unitmonths'] = 'Months';
$string['unityears'] = 'Years';
$string['userdateformat'] = 'User date format';
$string['validfor'] = 'Valid for ... (e.g. 1 year, 6 months)';
$string['validfor1year'] = 'Valid for one year';
$string['validfor2years'] = 'Valid for two years';
$string['validfor3years'] = 'Valid for three years';
$string['validfor4years'] = 'Valid for four years';
$string['validfor5years'] = 'Valid for five years';
$string['validforcustomday'] = 'Valid for {$a} day';
$string['validforcustomdays'] = 'Valid for {$a} days';
$string['validforcustommonth'] = 'Valid for {$a} month';
$string['validforcustommonths'] = 'Valid for {$a} months';
$string['validforcustomyear'] = 'Valid for {$a} year';
$string['validforcustomyears'] = 'Valid for {$a} years';
