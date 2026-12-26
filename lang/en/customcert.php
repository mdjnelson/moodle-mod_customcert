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
 * Language strings for the customcert module.
 *
 * @package    mod_customcert
 * @copyright  2013 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['activity'] = 'Activity';
$string['addcertpage'] = 'Add page';
$string['addelement'] = 'Add element';
$string['aligncenter'] = 'Centered';
$string['alignleft'] = 'Left alignment';
$string['alignment'] = 'Alignment';
$string['alignment_help'] = 'This property sets the horizontal alignment of the element. Some elements may not support this, while the behaviour of others may differ.';
$string['alignright'] = 'Right alignment';
$string['awardedto'] = 'Awarded to';
$string['cannotverifyallcertificates'] = 'You do not have the permission to verify all certificates on the site.';
$string['certificate'] = 'Certificate';
$string['certificateissuedbody'] = 'Your certificate \'{$a->certificatename}\' in {$a->coursefullname} has been issued. You can view it here: {$a->url}';
$string['certificateissuedsubject'] = 'Your certificate has been issued: {$a->certificatename}';
$string['certificatepage'] = 'Certificate page';
$string['certificatesperrun'] = 'Certificates per run';
$string['certificatesperrun_desc'] = 'Enter the number of certificates to process per scheduled task run where 0 means it will process all certificates.';
$string['code'] = 'Code';
$string['codegenerationmethod'] = 'Code generation method';
$string['codegenerationmethod_desc'] = 'Choose between the two methods for generating certificate codes.';
$string['codegenerationmethod_digitshyphens'] = '0123-4567-8901 (Digits with hyphens)';
$string['codegenerationmethod_upperlowerdigits'] = '6aOdbLEuoC (Upper/lower/digits random string)';
$string['completionemailed'] = 'Student is emailed their certificate';
$string['completionemailed_help'] = 'If enabled, the activity is marked complete when the certificate email has been sent to the student.';
$string['completionemailedemailerror'] = 'Certificate completion by email requires \'Email students\' to be enabled for this activity.';
$string['copy'] = 'Copy';
$string['coursetimereq'] = 'Required minutes in course';
$string['coursetimereq_help'] = 'Enter here the minimum amount of time, in minutes, that a student must be logged into the course before they will be able to receive
the certificate.';
$string['createtemplate'] = 'Create template';
$string['customcert:addinstance'] = 'Add a new custom certificate instance';
$string['customcert:manage'] = 'Manage a custom certificate';
$string['customcert:manageautomaticissuance'] = 'Manage automatic certificate issuance';
$string['customcert:manageemailmessages'] = 'Manage email subject and message settings';
$string['customcert:manageemailothers'] = 'Manage email others setting';
$string['customcert:manageemailstudents'] = 'Manage email students setting';
$string['customcert:manageemailteachers'] = 'Manage email teachers setting';
$string['customcert:managelanguages'] = 'Manage language on edit form';
$string['customcert:managenotifystudents'] = 'Manage notify students setting';
$string['customcert:manageprotection'] = 'Manage protection setting';
$string['customcert:managerequiredtime'] = 'Manage time required setting';
$string['customcert:manageverifyany'] = 'Manage verification setting';
$string['customcert:receiveissue'] = 'Receive a certificate';
$string['customcert:verifyallcertificates'] = 'Verify all certificates on the site';
$string['customcert:verifycertificate'] = 'Verify a certificate';
$string['customcert:view'] = 'View a custom certificate';
$string['customcert:viewallcertificates'] = 'View all certificates';
$string['customcert:viewreport'] = 'View course report';
$string['customcertsettings'] = 'Custom certificate settings';
$string['customfilenamepattern'] = 'Custom file name pattern';
$string['customfilenamepattern_help'] = 'Enter the pattern for naming certificate files. You can use placeholders such as {firstname}, {lastname}, {group}, {coursename}, {date}.';
$string['deletecertpage'] = 'Delete page';
$string['deleteconfirm'] = 'Delete confirmation';
$string['deleteelement'] = 'Delete element';
$string['deleteelementconfirm'] = 'Are you sure you want to delete this element?';
$string['deleteissueconfirm'] = 'Are you sure you want to delete this certificate issue?';
$string['deleteissuedcertificates'] = 'Delete issued certificates';
$string['deletepageconfirm'] = 'Are you sure you want to delete this certificate page?';
$string['deletetemplateconfirm'] = 'Are you sure you want to delete this certificate template?';
$string['deliveryoptiondownload'] = 'Send to the browser and force a file download';
$string['deliveryoptioninline'] = 'Send the file inline to the browser';
$string['deliveryoptions'] = 'Delivery options';
$string['description'] = 'Description';
$string['discardchanges'] = 'Discard changes';
$string['discardpositionchanges'] = 'Discard unsaved changes?';
$string['discardpositionchangesconfirm'] = 'The new element positions have not been saved and will be lost. Changes already saved from the Edit element form are not undone.';
$string['downloadallissuedcertificates'] = 'Download all issued certificates';
$string['downloadallissuedcertificatesnonefoundbody'] = 'There are currently no issued certificates to include in the zip file you requested.';
$string['downloadallissuedcertificatesnonefoundsubject'] = 'No issued certificates found to download';
$string['downloadallissuedcertificatesqueued'] = 'Your request to download all issued certificates has been queued. You will receive a notification with a link to download the zip file once it is ready. The file is temporary and is normally removed after 24 hours.';
$string['downloadallissuedcertificatesreadybody'] = 'Your zip file of all issued certificates is ready. You can download it here: {$a}. The file is temporary and is normally removed after 24 hours.';
$string['downloadallissuedcertificatesreadysubject'] = 'Your issued certificates download is ready';
$string['downloadallsitecertificates'] = 'Download all site certificates';
$string['downloadallsitecertificatesconfirm'] = 'Are you sure you want to queue a download of all certificates on the site? You will receive a notification with a link to download the zip file once it is ready.';
$string['downloadallsitecertificatesdesc'] = 'This will generate a zip file containing all the certificates on the site in the background. You will receive a notification with a link to download it once it is ready. Archives older than 24 hours are removed by the cleanup task.';
$string['downloadallsitecertificatesnonefoundbody'] = 'There are currently no certificates on the site to include in the zip file you requested.';
$string['downloadallsitecertificatesnonefoundsubject'] = 'No site certificates found to download';
$string['downloadallsitecertificatesqueued'] = 'Your request to download all site certificates has been queued. You will receive a notification with a link to download the zip file once it is ready.';
$string['downloadallsitecertificatesreadybody'] = 'Your zip file of all site certificates is ready. You can download it here: {$a}';
$string['downloadallsitecertificatesreadysubject'] = 'Your site certificates download is ready';
$string['draggableelement'] = 'draggable element';
$string['duplicate'] = 'Duplicate';
$string['duplicateconfirm'] = 'Duplicate confirmation';
$string['duplicatetemplateconfirm'] = 'Are you sure you want to duplicate this certificate template?';
$string['editcustomcert'] = 'Edit certificate';
$string['editelement'] = 'Edit element';
$string['edittemplate'] = 'Edit template';
$string['elementdefaultname'] = 'Element {$a}';
$string['elementheight'] = 'Height';
$string['elementheight_help'] = 'Specify the height of the element. If \'0\' is allowed it is automatically calculated.';
$string['elementname'] = 'Element name';
$string['elementname_help'] = 'This will be the name used to identify this element when editing a certificate. Note: this will not displayed on the PDF.';
$string['elementplugins'] = 'Element plugins';
$string['elements'] = 'Elements';
$string['elements_help'] = 'This is the list of elements that will be displayed on the certificate.

Please note: The elements are rendered in this order. The order can be changed by using the arrows next to each element.';
$string['elementtype'] = 'Element type';
$string['elementwidth'] = 'Width';
$string['elementwidth_help'] = 'Specify the width of the element. If \'0\' is allowed it is automatically calculated.';
$string['emailmessages'] = 'Email subjects and messages';
$string['emailmessagesinfo'] = 'Optionally customise the subject and message of the emails sent when a certificate is issued. A value set for the activity is used instead of the site-wide value, which is used instead of the default text. Leave a field empty to use the next one. A message replaces the greeting, body and link of the default email. Enter plain text, where line breaks are kept. These placeholders are replaced in the subject and message: {USER_FULL_NAME} (the full name of the user the certificate was issued to), {CERTIFICATE_NAME}, {COURSE_FULL_NAME}, {COURSE_SHORT_NAME} and {CERTIFICATE_LINK} (a link to the certificate). Other text in braces is left as entered. Language filters such as multi-language content are applied in the language of the recipient.';
$string['emailnonstudentbody'] = 'Attached is the certificate \'{$a->certificatename}\' for \'{$a->userfullname}\' for the course \'{$a->coursefullname}\'.';
$string['emailnonstudentbodyplaintext'] = 'Attached is the certificate \'{$a->certificatename}\' for \'{$a->userfullname}\' for the course \'{$a->coursefullname}\'.';
$string['emailnonstudentcertificatelinktext'] = 'View certificate report';
$string['emailnonstudentfooter'] = '<a href="{$a->emailcertificatelink}">{$a->emailcertificatelinktext}</a>.';
$string['emailnonstudentgreeting'] = 'Hi';
$string['emailnonstudentmessagecustom'] = 'Teacher and other recipient message';
$string['emailnonstudentmessagecustom_desc'] = 'The message of the emails sent to teachers and other recipients. If empty, the default message is used.';
$string['emailnonstudentmessagecustom_help'] = 'The message of the emails sent to teachers and other recipients. If empty, the site-wide message is used, and if that is empty too, the default message. The placeholders {USER_FULL_NAME}, {CERTIFICATE_NAME}, {COURSE_FULL_NAME}, {COURSE_SHORT_NAME} and {CERTIFICATE_LINK} are replaced.';
$string['emailnonstudentsubject'] = '{$a->coursefullname}: {$a->certificatename}';
$string['emailnonstudentsubjectcustom'] = 'Teacher and other recipient subject';
$string['emailnonstudentsubjectcustom_desc'] = 'The subject of the emails sent to teachers and other recipients. If empty, the default subject is used.';
$string['emailnonstudentsubjectcustom_help'] = 'The subject of the emails sent to teachers and other recipients. If empty, the site-wide subject is used, and if that is empty too, the default subject. The placeholders {USER_FULL_NAME}, {CERTIFICATE_NAME}, {COURSE_FULL_NAME}, {COURSE_SHORT_NAME} and {CERTIFICATE_LINK} are replaced.';
$string['emailothers'] = 'Email others';
$string['emailothers_help'] = 'If set, a copy of issued certificates is emailed to the specified email addresses (separated by a comma). This setting does not automatically issue certificates. <strong>Warning:</strong> Setting this field before you have finished creating the certificate may result in recipients receiving incomplete certificates.';
$string['emailstudentbody'] = 'Attached is your certificate \'{$a->certificatename}\' for the course \'{$a->coursefullname}\'.';
$string['emailstudentbodyplaintext'] = 'Attached is your certificate \'{$a->certificatename}\' for the course \'{$a->coursefullname}\'.';
$string['emailstudentcertificatelinktext'] = 'View certificate';
$string['emailstudentfooter'] = '<a href="{$a->emailcertificatelink}">{$a->emailcertificatelinktext}</a>.';
$string['emailstudentgreeting'] = 'Dear {$a}';
$string['emailstudentmessagecustom'] = 'Student message';
$string['emailstudentmessagecustom_desc'] = 'The message of the emails sent to the students the certificates are issued to. If empty, the default message is used.';
$string['emailstudentmessagecustom_help'] = 'The message of the emails sent to the students the certificates are issued to. If empty, the site-wide message is used, and if that is empty too, the default message. The placeholders {USER_FULL_NAME}, {CERTIFICATE_NAME}, {COURSE_FULL_NAME}, {COURSE_SHORT_NAME} and {CERTIFICATE_LINK} are replaced.';
$string['emailstudents'] = 'Email students';
$string['emailstudents_help'] = 'If enabled, certificates are automatically issued to eligible students and emailed to them. <strong>Warning:</strong> Enabling this setting before you have finished creating the certificate may result in students receiving an incomplete certificate.';
$string['emailstudentsubject'] = '{$a->coursefullname}: {$a->certificatename}';
$string['emailstudentsubjectcustom'] = 'Student subject';
$string['emailstudentsubjectcustom_desc'] = 'The subject of the emails sent to the students the certificates are issued to. If empty, the default subject is used.';
$string['emailstudentsubjectcustom_help'] = 'The subject of the emails sent to the students the certificates are issued to. If empty, the site-wide subject is used, and if that is empty too, the default subject. The placeholders {USER_FULL_NAME}, {CERTIFICATE_NAME}, {COURSE_FULL_NAME}, {COURSE_SHORT_NAME} and {CERTIFICATE_LINK} are replaced.';
$string['emailteachers'] = 'Email teachers';
$string['emailteachers_help'] = 'If enabled, teachers are emailed a copy of issued certificates. This setting does not automatically issue certificates. <strong>Warning:</strong> Enabling this setting before you have finished creating the certificate may result in teachers receiving incomplete certificates.';
$string['errorcreatetempdir'] = 'Could not create a temporary directory for the certificate download.';
$string['errorcreatezip'] = 'Could not create the certificate download zip archive.';
$string['errorlockingcertificate'] = 'The certificate is currently being generated by another request. Please try again.';
$string['errorlockingissue'] = 'The certificate is currently being issued by another request. Please try again.';
$string['errorstoringcertificate'] = 'The certificate could not be stored on the server.';
$string['eventelementcreated'] = 'Custom certificate element created';
$string['eventelementdeleted'] = 'Custom certificate element deleted';
$string['eventelementupdated'] = 'Custom certificate element updated';
$string['eventissuecreated'] = 'Custom certificate issue created';
$string['eventissuedeleted'] = 'Custom certificate issue deleted';
$string['eventpagecreated'] = 'Custom certificate page created';
$string['eventpagedeleted'] = 'Custom certificate page deleted';
$string['eventpageupdated'] = 'Custom certificate page updated';
$string['eventtemplatecreated'] = 'Custom certificate template created';
$string['eventtemplatedeleted'] = 'Custom certificate template deleted';
$string['eventtemplateduplicated'] = 'Custom certificate template duplicated';
$string['eventtemplateupdated'] = 'Custom certificate template updated';
$string['exampledatawarning'] = 'Some of these values may just be an example to ensure positioning of the elements is possible.';
$string['exporttemplate'] = 'Export template';
$string['font'] = 'Font';
$string['font_help'] = 'The font used when generating this element.';
$string['fontcolour'] = 'Colour';
$string['fontcolour_help'] = 'The colour of the font.';
$string['fontsize'] = 'Size';
$string['fontsize_help'] = 'The size of the font in points.';
$string['getcustomcert'] = 'View certificate';
$string['gradeoutcome'] = 'Outcome';
$string['height'] = 'Height';
$string['height_help'] = 'This is the height of the certificate PDF in mm. For reference an A4 piece of paper is 297mm high and a letter is 279mm high.';
$string['importfailed'] = 'The template could not be imported. Please check the file and try again.';
$string['importsuccessful'] = 'Successfully imported template';
$string['importtemplate'] = 'Import template';
$string['includeinnotvisiblecourses'] = 'Include certificates in hidden courses or categories';
$string['includeinnotvisiblecourses_desc'] = 'Certificates from hidden courses, or from courses in a hidden category, are not processed by default. If you want to include them, enable this setting.';
$string['invalidcode'] = 'Invalid code supplied.';
$string['invalidcolour'] = 'Invalid colour chosen, please enter a valid HTML colour name, or a six-digit, or three-digit hexadecimal colour.';
$string['invalidelementwidthorheightnotnumber'] = 'Please enter a valid number.';
$string['invalidelementwidthorheightzeroallowed'] = 'Please enter a number greater than or equal to 0.';
$string['invalidelementwidthorheightzeronotallowed'] = 'Please enter a number greater than 0.';
$string['invalidheight'] = 'The height has to be a valid number greater than 0.';
$string['invalidmargin'] = 'The margin has to be a valid number greater than 0.';
$string['invalidposition'] = 'Please select a positive number for position {$a}.';
$string['invalidwidth'] = 'The width has to be a valid number greater than 0.';
$string['issueautomatically'] = 'Issue certificates automatically';
$string['issueautomatically_help'] = 'When enabled, certificates are automatically issued to eligible users by the scheduled task, independently of any email recipients.';
$string['keeplocalcopy'] = 'Keep a copy of generated certificates';
$string['keeplocalcopy_help'] = 'When enabled, a copy of the certificate is stored on the server when its PDF is first generated. Subsequent requests use the stored certificate instead of generating it again. A stored certificate keeps the language it was first generated in, and changes to the certificate template or dynamic content will not affect it. Disabling this setting does not delete stored certificates: they are not used while it is disabled, and are used again if it is re-enabled. A stored certificate is deleted when its issue is deleted.';
$string['landscape'] = 'Landscape';
$string['leftmargin'] = 'Left margin';
$string['leftmargin_help'] = 'This is the left margin of the certificate PDF in mm.';
$string['listofissuedcertificates'] = 'Issued certificates: {$a}';
$string['load'] = 'Load';
$string['loadtemplate'] = 'Load template';
$string['loadtemplatemsg'] = 'Are you sure you wish to load this template? This will remove any existing pages and elements for this certificate.';
$string['managetemplates'] = 'Manage templates';
$string['managetemplatesdesc'] = 'This link will take you to a new screen where you will be able to manage templates used by Custom certificate activities in courses.';
$string['messageprovider:certificateissued'] = 'Notification that a certificate has been issued';
$string['messageprovider:sitecertificatesdownloadready'] = 'Notification that a site certificates download is ready';
$string['modify'] = 'Modify';
$string['modulename'] = 'Custom certificate';
$string['modulename_help'] = 'This module allows for the dynamic generation of PDF certificates.';
$string['modulename_link'] = 'Custom_certificate_module';
$string['modulename_summary'] = 'Create personalised PDF certificates for learners using customisable layouts, images and dynamic content to recognise achievements, course completion or participation.';
$string['modulenameplural'] = 'Custom certificates';
$string['mycertificates'] = 'My certificates';
$string['mycertificatesdescription'] = 'These are the certificates you have been issued by either email or downloading manually.';
$string['name'] = 'Name';
$string['nametoolong'] = 'You have exceeded the maximum length allowed for the name';
$string['nocustomcerts'] = 'There are no certificates for this course';
$string['noelementselected'] = 'No element selected.';
$string['noelementsonpage'] = 'There are no elements on this page.';
$string['noimage'] = 'No image';
$string['norecipients'] = 'No recipients';
$string['norecipientsfound'] = 'No recipients match your search.';
$string['notemplates'] = 'No templates';
$string['notifystudents'] = 'Notify students';
$string['notifystudents_help'] = 'If set, students will receive a Moodle notification when their certificate is issued. This is independent of the \'Email students\' setting and does not attach the certificate. Students can change how they receive the notification in their notification preferences. Students who have already been issued a certificate are not notified.';
$string['notissued'] = 'Not awarded';
$string['notverified'] = 'Not verified';
$string['numbersuffix_nd_as_in_second'] = 'nd';
$string['numbersuffix_rd_as_in_third'] = 'rd';
$string['numbersuffix_st_as_in_first'] = 'st';
$string['options'] = 'Options';
$string['page'] = 'Page {$a}';
$string['pluginadministration'] = 'Custom certificate administration';
$string['pluginname'] = 'Custom certificate';
$string['portrait'] = 'Portrait';
$string['position'] = 'Position';
$string['positionconstrained'] = 'The position was limited to keep the element within the page margins.';
$string['positioninvalid'] = 'Enter a whole number of millimetres.';
$string['positionnoselection'] = 'Select an element to set its position.';
$string['positionoutofbounds'] = 'This element extends beyond the page margins.';
$string['positionreftopcenter'] = 'Measured in mm from the top-left corner of the page to the centre of the top edge of the element.';
$string['positionreftopleft'] = 'Measured in mm from the top-left corner of the page to the top-left corner of the element.';
$string['positionreftopright'] = 'Measured in mm from the top-left corner of the page to the top-right corner of the element.';
$string['positionssaved'] = 'Saved';
$string['positionssavefailed'] = 'Your changes could not be saved. They have been kept, so you can try again.';
$string['positionssaving'] = 'Saving...';
$string['positionsunsaved'] = 'Unsaved changes';
$string['positionxmm'] = 'X (mm)';
$string['positionymm'] = 'Y (mm)';
$string['posx'] = 'Position X';
$string['posx_help'] = 'This is the position in mm from the top left corner you wish the element\'s reference point to locate in the x direction.';
$string['posy'] = 'Position Y';
$string['posy_help'] = 'This is the position in mm from the top left corner you wish the element\'s reference point to locate in the y direction.';
$string['preventcopy'] = 'Prevent copy';
$string['preventcopy_desc'] = 'Enable protection from copy action.';
$string['preventmodify'] = 'Prevent modify';
$string['preventmodify_desc'] = 'Enable protection from modify action.';
$string['preventprint'] = 'Prevent print';
$string['preventprint_desc'] = 'Enable protection from print action.';
$string['print'] = 'Print';
$string['privacy:metadata:core_files'] = 'Temporary zip archives of the issued certificates requested by a teacher are stored for about 24 hours, after which they are removed. When the activity is set to keep a copy of generated certificates, the PDF of each issued certificate is also stored with the issue, until the issue is deleted.';
$string['privacy:metadata:core_message'] = 'Students can be sent a notification through the messaging system when their certificate is issued.';
$string['privacy:metadata:customcert_issues'] = 'The list of issued certificates';
$string['privacy:metadata:customcert_issues:code'] = 'The code that belongs to the certificate';
$string['privacy:metadata:customcert_issues:customcertid'] = 'The ID of the certificate';
$string['privacy:metadata:customcert_issues:emailed'] = 'Whether or not the certificate was emailed';
$string['privacy:metadata:customcert_issues:studentemailed'] = 'Whether or not the certificate was successfully emailed to the student';
$string['privacy:metadata:customcert_issues:timecreated'] = 'The time the certificate was issued';
$string['privacy:metadata:customcert_issues:userid'] = 'The ID of the user who was issued the certificate';
$string['rearrangeelements'] = 'Reposition elements';
$string['rearrangeelementsheading'] = 'Drag elements to reposition them. Select an element on the page or in the elements list, then use \'Edit element\' to change it.';
$string['receiveddate'] = 'Awarded on';
$string['redo'] = 'Redo';
$string['refpoint'] = 'Reference point location';
$string['refpoint_help'] = 'The reference point is the location of an element from which its x and y coordinates are determined. It is indicated by the \'+\' that appears in the centre or corners of the element.';
$string['replacetemplate'] = 'Replace';
$string['requiredtimenotmet'] = 'You must spend at least a minimum of {$a->requiredtime} minutes in the course before you can access this certificate.';
$string['returncourse'] = 'Return to course button';
$string['returncourse_desc'] = 'Display a "Return to course" button on the view certificate page.';
$string['returncourselabel'] = 'Return to course page';
$string['rightmargin'] = 'Right margin';
$string['rightmargin_help'] = 'This is the right margin of the certificate PDF in mm.';
$string['save'] = 'Save';
$string['saveandclose'] = 'Save and close';
$string['saveandcontinue'] = 'Save and continue';
$string['savechanges'] = 'Save changes';
$string['savechangespreview'] = 'Save changes and preview';
$string['savetemplate'] = 'Save template';
$string['scheduledtaskconfigdesc'] = 'Configure the settings for the scheduled task that processes certificates.';
$string['scheduledtaskconfigheading'] = 'Scheduled task configuration';
$string['search:activity'] = 'Custom certificate - activity information';
$string['searchrecipients'] = 'Search recipients';
$string['selectedelement'] = 'Selected element: {$a}';
$string['setprotection'] = 'Set protection';
$string['setprotection_help'] = 'Choose the actions you wish to prevent users from performing on this certificate.';
$string['showposxy'] = 'Show position X and Y';
$string['showposxy_desc'] = 'This will show the X and Y position when editing of an element, allowing the user to accurately specify the location.

This isn\'t required if you plan on solely using the drag and drop interface for this purpose.';
$string['storedcertificates'] = 'Stored certificates';
$string['studentemailedunknown'] = 'Unknown (predates this feature)';
$string['subplugintype_customcertelement'] = 'Element';
$string['subplugintype_customcertelement_plural'] = 'Elements';
$string['taskcleanupsitecertificatesdownloads'] = 'Clean up old site certificates download archives';
$string['taskemailcertificate'] = 'Handles emailing certificates.';
$string['taskgenerateinstancecertificatesdownload'] = 'Generate issued certificates download archive';
$string['taskgeneratesitecertificatesdownload'] = 'Generate site certificates download archive';
$string['taskissuecertificate'] = 'Issue certificates task';
$string['templatename'] = 'Template name';
$string['templatenameexists'] = 'That template name is currently in use, please choose another.';
$string['topcenter'] = 'Center';
$string['topleft'] = 'Top left';
$string['topright'] = 'Top right';
$string['type'] = 'Type';
$string['undo'] = 'Undo';
$string['unknownelementtype'] = 'Unknown element type';
$string['uploadimage'] = 'Upload image';
$string['uploadimagedesc'] = 'This link will take you to a new screen where you will be able to upload images. Images uploaded using
this method will be available throughout your site to all users who are able to create a certificate.';
$string['useadhoc'] = 'Use email certificate ad-hoc task';
$string['useadhoc_desc'] = 'When enabled, emails related to certificates will be handled immediately through an ad-hoc task created for each issue. When disabled, emails will be managed by the regular scheduled task.

Enabling this option may improve the performance of the scheduled task by offloading email processing to ad-hoc tasks.';
$string['usecustomfilename'] = 'Use custom file name pattern';
$string['usecustomfilename_help'] = 'If enabled, you can define a custom file name pattern for certificates using placeholders. The placeholders are {FIRST_NAME}, {LAST_NAME}, {GROUP_NAME}, {COURSE_SHORT_NAME}, {COURSE_FULL_NAME} and {ISSUE_DATE}.';
$string['verified'] = 'Verified';
$string['verify'] = 'Verify';
$string['verifyallcertificates'] = 'Allow verification of all certificates';
$string['verifyallcertificates_desc'] = 'When this setting is enabled any person (including users not logged in) can visit the link \'{$a}\' in order to verify any certificate on the site, rather than having to go to the verification link for each certificate.

Note - this only applies to certificates where \'Allow anyone to verify a certificate\' has been set to \'Yes\' in the certificate settings.';
$string['verifycertificate'] = 'Verify certificate';
$string['verifycertificateanyone'] = 'Allow anyone to verify a certificate';
$string['verifycertificateanyone_help'] = 'This setting enables anyone with the certificate verification link (including users not logged in) to verify a certificate.';
$string['verifycertificatedesc'] = 'This link will take you to a new screen where you will be able to verify certificates on the site';
$string['width'] = 'Width';
$string['width_help'] = 'This is the width of the certificate PDF in mm. For reference an A4 piece of paper is 210mm wide and a letter is 216mm wide.';
$string['zoom'] = 'Zoom';
$string['zoomfitwidth'] = 'Fit to width';
$string['zoomin'] = 'Zoom in';
$string['zoomout'] = 'Zoom out';
$string['zoompercent'] = '{$a}%';
