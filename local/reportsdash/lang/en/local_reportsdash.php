<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English strings.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['aboutwidget'] = 'About {$a}';
$string['activity'] = 'Activity';
$string['addwidget'] = 'Add widget';
$string['agg_avg'] = 'Average';
$string['agg_count'] = 'Count';
$string['agg_max'] = 'Maximum';
$string['agg_min'] = 'Minimum';
$string['agg_none'] = 'None (value as is)';
$string['agg_sum'] = 'Sum';
$string['aggregation'] = 'Aggregation';
$string['aihelper'] = 'Write the query with an AI assistant';
$string['aihelper_copied'] = 'Copied. Paste it into your AI assistant.';
$string['aihelper_copy'] = 'Copy prompt';
$string['aihelper_copyfailed'] = 'Could not copy. Use Download the guide instead.';
$string['aihelper_download'] = 'Download the guide';
$string['aihelper_example'] = 'For example: students who have not logged in for 14 days, per course, with their last access, so teachers can follow up.';
$string['aihelper_heading'] = 'What the report should show';
$string['aihelper_later'] = '(I will describe it in my next message.)';
$string['aihelper_need'] = 'What should the report show?';
$string['aihelper_privacy'] = 'The prompt holds no data from this site, only the plugin\'s rules, your Moodle version and database type. Do not paste personal data into an assistant; check every query before you save it.';
$string['aihelper_step1'] = 'Describe in your own words what the report should show.';
$string['aihelper_step2'] = 'Press Copy prompt and paste it into any AI assistant (ChatGPT, Claude, Copilot, Gemini...). The prompt tells it this plugin\'s rules, placeholders, filters and the Moodle tables, so the query it writes can be used here.';
$string['aihelper_step3'] = 'Paste the query it gives back into the SQL field below and save. If it is refused, paste the message back to the assistant.';
$string['apply'] = 'Apply';
$string['audience'] = 'Who can view';
$string['audience_all'] = 'Everyone who can see the page it is on';
$string['audience_cohort'] = 'Members of these cohorts';
$string['audience_help'] = 'People who can edit dashboards, and people with "View all dashboards", always see it. For a course dashboard or a dashboard in a course block, "Everyone" means everyone in that course; roles are checked in that course.';
$string['audience_none'] = 'Only dashboard editors';
$string['audience_role'] = 'Users with these roles';
$string['availablecolumns'] = 'Columns in this source';
$string['backtodashboard'] = 'Back to {$a}';
$string['bucket'] = 'Group dates by';
$string['bucket_day'] = 'Day';
$string['bucket_help'] = 'When the dimension is a date (a Unix timestamp column), group rows into days, weeks, months or years. Empty periods are shown as zero.';
$string['bucket_month'] = 'Month';
$string['bucket_none'] = 'Do not group';
$string['bucket_week'] = 'Week';
$string['bucket_year'] = 'Year';
$string['builtin:course_activity'] = 'Activity per course';
$string['builtin:course_activity_desc'] = 'Active users, actions and hours spent in each course. From the nightly activity summary.';
$string['builtin:course_completion'] = 'Course completion';
$string['builtin:course_completion_desc'] = 'For each course with completion tracking: active enrolled users, how many completed the course, and the completion rate in percent.';
$string['builtin:courses_overview'] = 'Courses overview';
$string['builtin:courses_overview_desc'] = 'Every course with its category, start date, visibility and number of active enrolled users.';
$string['builtin:daily_activity'] = 'Daily activity';
$string['builtin:daily_activity_desc'] = 'Active users, actions and hours spent per day. From the nightly activity summary.';
$string['builtin:enrolments'] = 'Enrolments';
$string['builtin:enrolments_desc'] = 'New enrolments per day, course and enrolment method.';
$string['builtin:grade_distribution'] = 'Grade distribution';
$string['builtin:grade_distribution_desc'] = 'How many learners have a course total in each 10% band.';
$string['builtin:learner_progress'] = 'Learner progress';
$string['builtin:learner_progress_desc'] = 'For each learner (users with a student role) and course: activities completed, activities with completion, progress in percent and last access.';
$string['builtin:my_courses'] = 'My courses';
$string['builtin:my_courses_desc'] = 'The viewer\'s own courses: progress, the course grade they are allowed to see, and last access. Each viewer sees only their own data.';
$string['builtin:new_users'] = 'New users';
$string['builtin:new_users_desc'] = 'Accounts created per day and authentication method.';
$string['builtin:time_spent'] = 'Time spent per learner';
$string['builtin:time_spent_desc'] = 'Estimated hours and actions of each user per course, with the last active day. From the nightly activity summary.';
$string['builtingroup_activity'] = 'Activity';
$string['builtingroup_courses'] = 'Courses';
$string['builtingroup_learners'] = 'Learners';
$string['builtingroup_users'] = 'Users';
$string['builtinmissing'] = 'The pre-built report "{$a}" does not exist.';
$string['builtinname'] = 'Name';
$string['builtinname_help'] = 'Leave empty to use the report\'s own name.';
$string['builtinreport'] = 'Pre-built report';
$string['builtinreport_help'] = 'A report that comes with the plugin and needs no SQL. On a course dashboard it shows only that course; elsewhere the course filter applies.';
$string['builtinunavailable'] = 'This pre-built report cannot run on this site. Activity reports need the standard log.';
$string['cachedef_results'] = 'Report query results';
$string['cachettl'] = 'Cache results for';
$string['cachettl_help'] = 'How long results are reused before the query runs again. People only share cached results when the query and all its values are identical. 0 turns caching off.';
$string['chart_area'] = 'Area';
$string['chart_bar'] = 'Bar';
$string['chart_barline'] = 'Bar and line';
$string['chart_bubble'] = 'Bubble';
$string['chart_doughnut'] = 'Doughnut';
$string['chart_hbar'] = 'Horizontal bar';
$string['chart_line'] = 'Line';
$string['chart_pie'] = 'Pie';
$string['chart_polararea'] = 'Polar area';
$string['chart_radar'] = 'Radar';
$string['chart_scatter'] = 'Scatter';
$string['chart_stackedbar'] = 'Stacked bar';
$string['chartoptions'] = 'Chart';
$string['chartsummary'] = 'Chart: {$a}. A data table follows.';
$string['charttype'] = 'Chart type';
$string['confirmdeletedashboard'] = 'Delete the dashboard "{$a}" and all its widgets?';
$string['confirmdeleteschedule'] = 'Delete this scheduled email?';
$string['confirmdeletesource'] = 'Delete the source "{$a}"?';
$string['confirmdeletewidget'] = 'Delete the widget "{$a}"?';
$string['dashboards'] = 'Dashboards';
$string['dashnotshared'] = 'This dashboard is not shared with you. If you need it, ask the person who made it.';
$string['datamapping'] = 'Data';
$string['datatable'] = 'Chart data';
$string['decimals'] = 'Decimal places';
$string['defaultperiod'] = 'Opens showing';
$string['defaultperiod_help'] = 'The period the dashboard shows when it opens. Viewers can pick another period from the Period list. A dashboard in a block always shows this period.';
$string['deletewidget'] = 'Delete widget';
$string['dimension'] = 'Dimension (x axis / slices)';
$string['dimension_help'] = 'The column whose values become the x-axis labels or pie slices. Leave empty for one point per row.';
$string['disabled'] = 'Disabled';
$string['donelayout'] = 'Done';
$string['download'] = 'Download';
$string['downloadcsv'] = 'Download CSV';
$string['downloadexcel'] = 'Download Excel';
$string['drillclear'] = 'Remove this filter';
$string['drillhint'] = 'Show only {$a} in the other widgets';
$string['drilllabel'] = 'Showing only:';
$string['editdashboard'] = 'Edit dashboard';
$string['editlayout'] = 'Edit layout';
$string['editschedule'] = 'Edit scheduled email';
$string['editsource'] = 'Edit source';
$string['editwidget'] = 'Edit widget';
$string['emailallperiod'] = 'all data';
$string['emaildaterange'] = 'Data';
$string['emaildaterange_all'] = 'All';
$string['emaildaterange_help'] = 'Since the previous email: the date filter is set to the last day, week or month. All: no date filter.';
$string['emaildaterange_period'] = 'Since the previous email';
$string['emailintro'] = '{$a->name}, {$a->period}.';
$string['emailopen'] = 'Open the dashboard';
$string['emailperiod'] = '{$a->from} to {$a->to}';
$string['emailrows'] = '{$a} rows';
$string['emailschedule'] = 'Email on a schedule';
$string['emailschedule_help'] = 'Send this dashboard to people every day, week or month';
$string['emailssent'] = 'Emails sent: {$a}';
$string['emailsubject'] = '{$a->name}: {$a->period}';
$string['enabled'] = 'Enabled';
$string['exportdashboard'] = 'Export dashboard';
$string['exportedon'] = 'Exported on {$a}';
$string['exportfailed'] = 'The dashboard could not be exported.';
$string['exporthtml'] = 'Web page (HTML)';
$string['exporthtml_help'] = 'Opens without Moodle: charts as images, with their data as tables';
$string['exportimage'] = 'Image (PNG)';
$string['exportimage_help'] = 'The whole dashboard as one picture';
$string['exporting'] = 'Preparing the export. Every widget is loaded first.';
$string['exportjson'] = 'Download as JSON';
$string['exportpdf'] = 'PDF';
$string['exportpdf_help'] = 'A4 landscape pages, ready to share';
$string['exportpng'] = 'Download chart image';
$string['filter_course'] = 'Course';
$string['filter_daterange'] = 'Date range';
$string['filterfrom'] = 'From';
$string['filterto'] = 'To';
$string['format_duration'] = 'Duration (seconds)';
$string['format_number'] = 'Number';
$string['format_percent'] = 'Percentage';
$string['frequency'] = 'Frequency';
$string['frequency_daily'] = 'Daily';
$string['frequency_monthly'] = 'Monthly';
$string['frequency_weekly'] = 'Weekly';
$string['fromfile'] = 'A file exported from a dashboard';
$string['fromtemplate'] = 'A template';
$string['globalfilters'] = 'Filters';
$string['globalfilters_help'] = 'Filters shown above the dashboard. A widget responds to a filter only if its SQL uses the matching placeholder: %%FILTER_STARTTIME:column%%, %%FILTER_ENDTIME:column%% (or %%STARTTIME%% / %%ENDTIME%%) for dates, %%FILTER_COURSES:column%% for the course.';
$string['groupother'] = 'Group the rest as "Other"';
$string['height'] = 'Height (rows)';
$string['imported'] = 'Dashboard created';
$string['importfile'] = 'Dashboard file';
$string['importfile_help'] = 'A .json file made with "Download as JSON" on this or another site. Its sources are matched to existing ones you may use; new SQL sources need the permission to write SQL.';
$string['importintro'] = 'Templates use the pre-built reports, so they work straight away. Nobody else sees the new dashboard until you choose its audience.';
$string['importinvalid'] = 'This is not a dashboard file, or it is damaged.';
$string['importname'] = 'Name';
$string['importname_help'] = 'Leave empty to use the name in the template or file.';
$string['importnewer'] = 'This file was made by a newer version of the plugin.';
$string['importreportmissing'] = 'The source "{$a}" uses a Report builder report that does not exist here or that you cannot view.';
$string['importsourcedenied'] = 'The source "{$a}" is not on this site and you may not create it.';
$string['incourses'] = 'Every course';
$string['incourses_help'] = 'The dashboard is offered under Dashboards in every course, and each course sees only its own data, like a course report. Its audience decides who sees it there, for example teachers.';
$string['incourses_label'] = 'Show in every course, with that course\'s data';
$string['invalidcoursefilter'] = 'You cannot view data for that course.';
$string['invalidjson'] = 'Invalid JSON.';
$string['invalidsource'] = 'Choose a data source you can use.';
$string['kpicolumn'] = 'Value column';
$string['kpicompare'] = 'Compare with the previous period';
$string['kpicompare_help'] = 'When the dashboard has a date range, run the query again for the period of the same length just before it and show the change.';
$string['kpiformat'] = 'Format';
$string['kpiicon'] = 'Icon';
$string['kpiicon_activity'] = 'Activity';
$string['kpiicon_auto'] = 'Automatic (from the title)';
$string['kpiicon_completion'] = 'Completion';
$string['kpiicon_courses'] = 'Courses';
$string['kpiicon_enrolments'] = 'Enrolments';
$string['kpiicon_grades'] = 'Grades';
$string['kpiicon_time'] = 'Time';
$string['kpiicon_users'] = 'People';
$string['kpioptions'] = 'Number tile';
$string['lastrun'] = 'Last email';
$string['layoutsaved'] = 'Layout saved';
$string['layoutsavefailed'] = 'The layout could not be saved.';
$string['limit'] = 'Show at most (0 = all)';
$string['loadfailed'] = 'This widget could not be loaded.';
$string['loading'] = 'Loading';
$string['maxrows'] = 'Maximum rows';
$string['maxrows_desc'] = 'The most rows read from any one query. Larger results are cut short and marked as such.';
$string['monthday'] = 'Day of the month';
$string['newbuiltinsource'] = 'New pre-built report source';
$string['newdashboard'] = 'New dashboard';
$string['newfromtemplate'] = 'New from template or file';
$string['newrbsource'] = 'New Report builder source';
$string['newschedule'] = 'New scheduled email';
$string['newsource'] = 'New SQL source';
$string['nextrun'] = 'Next email';
$string['nodashboards'] = 'There are no dashboards for you here yet.';
$string['nodata'] = 'No data';
$string['nomatchingrows'] = 'No rows contain "{$a}".';
$string['noreports'] = 'There are no custom reports you can view. Create one in Site administration > Reports > Report builder.';
$string['norows'] = 'The query returned no rows.';
$string['noschedules'] = 'This dashboard is not emailed to anyone yet.';
$string['nosources'] = 'There are no data sources yet.';
$string['nosourcesavailable'] = 'There are no data sources you can use. Someone with permission to write SQL must create one first.';
$string['nowidgets'] = 'This dashboard has no widgets yet.';
$string['ofallrows'] = '(searched {$a} rows)';
$string['other'] = 'Other';
$string['period'] = 'Period';
$string['period_30d'] = 'Last 30 days';
$string['period_7d'] = 'Last 7 days';
$string['period_90d'] = 'Last 90 days';
$string['period_all'] = 'All time';
$string['period_custom'] = 'Custom dates';
$string['period_year'] = 'This year';
$string['pluginname'] = 'Configurable reports and dashboards';
$string['pluginsettings'] = 'Configurable reports and dashboards settings';
$string['preparenow'] = 'Prepare now';
$string['preparing'] = 'Preparing activity figures';
$string['preview'] = 'Preview';
$string['previewchoose'] = 'Choose a data source to see a preview.';
$string['previewtext'] = 'Text widgets show their text as written.';
$string['previousperiod'] = 'vs previous period';
$string['print'] = 'Print';
$string['privacy:metadata:audience'] = 'Who may view each dashboard.';
$string['privacy:metadata:cache'] = 'Query results are cached for a short time.';
$string['privacy:metadata:dash'] = 'Dashboards.';
$string['privacy:metadata:dash:name'] = 'Name of the dashboard.';
$string['privacy:metadata:email'] = 'Scheduled dashboard emails are sent to the recipients\' email addresses.';
$string['privacy:metadata:email:data'] = 'A summary of the dashboard\'s data, and CSV files for recipients who may download data';
$string['privacy:metadata:email:email'] = 'The recipient\'s email address';
$string['privacy:metadata:ownerid'] = 'The user who created it.';
$string['privacy:metadata:schedule'] = 'Scheduled emails of dashboards.';
$string['privacy:metadata:schedule:recipients'] = 'The users who receive the email';
$string['privacy:metadata:schedule:userid'] = 'The user who made the schedule';
$string['privacy:metadata:source'] = 'Data sources (reports).';
$string['privacy:metadata:source:name'] = 'Name of the source.';
$string['privacy:metadata:stat'] = 'A daily summary of each user\'s activity per course, used by the activity reports.';
$string['privacy:metadata:stat:courseid'] = 'The course';
$string['privacy:metadata:stat:day'] = 'The day';
$string['privacy:metadata:stat:events'] = 'Number of actions that day';
$string['privacy:metadata:stat:timespent'] = 'Estimated time spent that day';
$string['privacy:metadata:stat:userid'] = 'The user';
$string['privacy:metadata:timemodified'] = 'When it was last changed.';
$string['privacy:metadata:usermodified'] = 'The user who last changed it.';
$string['privacy:metadata:widget'] = 'Widgets on dashboards.';
$string['queryfailed'] = 'The query failed. Check the SQL of this source.';
$string['querytimelimit'] = 'Query time limit';
$string['querytimelimit_desc'] = 'PHP time allowed for one report query. 0 keeps the server default. The database may have its own statement timeout.';
$string['recipients'] = 'Recipients';
$string['recipients_help'] = 'Only recipients who can view the dashboard receive it.';
$string['report'] = 'Custom report';
$string['report_help'] = 'A custom report from Report builder. Its columns, conditions, sorting and each viewer\'s own filters are used. Number, date and yes/no columns keep their raw values, so they can be charted and grouped by date.';
$string['reportbuilderdisabled'] = 'Custom reports are turned off on this site.';
$string['reportcurrent'] = 'Report {$a} (you cannot view it)';
$string['reportmissing'] = 'Choose a custom report. The report may have been deleted.';
$string['reportsdash:export'] = 'Download report and widget data';
$string['reportsdash:managedashboards'] = 'Create and edit all dashboards';
$string['reportsdash:manageowndashboards'] = 'Create dashboards and edit your own';
$string['reportsdash:managesources'] = 'Create and edit non-SQL data sources';
$string['reportsdash:managesql'] = 'Create and edit custom SQL sources';
$string['reportsdash:view'] = 'View dashboards shared with you';
$string['reportsdash:viewall'] = 'View all dashboards and sources';
$string['rowcount'] = '{$a} rows';
$string['schedules'] = 'Scheduled emails';
$string['schedulesintro'] = 'Each recipient gets a summary of the dashboard\'s widgets and a link to it. Recipients who may download data also get the data as CSV files in a zip. Each email is made with the recipient\'s own permissions: people who cannot view the dashboard get nothing.';
$string['searchrows'] = 'Search rows';
$string['sendat'] = 'Time';
$string['sendat_help'] = 'Hour of the day in the site\'s timezone. Emails go out with the next run of the scheduled task after this time.';
$string['sendnow'] = 'Send now';
$string['series'] = 'Values';
$string['series_help'] = 'One value per line, as column:aggregation:label. Aggregation is one of none, count, sum, avg, min, max. Examples:

    enrolments:sum:Enrolments
    userid:count

Leave empty to plot every numeric column.';
$string['shared'] = 'Others can use this source';
$string['shared_help'] = 'If ticked, anyone who can edit a dashboard can add widgets that use this source. The SQL itself stays visible only to people who can write SQL.';
$string['showingrows'] = 'Rows {$a->from}–{$a->to} of {$a->total}';
$string['showlegend'] = 'Show legend';
$string['size'] = 'Size';
$string['sort'] = 'Sort';
$string['sort_label_asc'] = 'By label, A to Z';
$string['sort_label_desc'] = 'By label, Z to A';
$string['sort_none'] = 'As returned';
$string['sort_value_asc'] = 'By value, smallest first';
$string['sort_value_desc'] = 'By value, largest first';
$string['source'] = 'Data source';
$string['sourceinuse'] = 'This source is used by {$a} widget(s). Remove those widgets first.';
$string['sources'] = 'Data sources';
$string['sourcetype_builtin'] = 'Pre-built';
$string['sourcetype_reportbuilder'] = 'Report builder';
$string['sourcetype_sql'] = 'SQL';
$string['splitby'] = 'Split into series by';
$string['splitby_help'] = 'A column whose distinct values each become a separate series, for example one line per course. Uses the first value line.';
$string['sql'] = 'SQL query';
$string['sql_help'] = 'One SELECT (or WITH) query. Write table names in braces, e.g. {user}, so the site prefix is added. Placeholders:

* %%COURSEID%%, %%USERID%%, %%CATEGORYID%%, %%SITEID%%: the current course, viewer, category and site
* %%STARTTIME%%, %%ENDTIME%%: the dashboard date range (0 and now if not set)
* %%WWWROOT%%: the site address
* %%FILTER_COURSES:c.id%%: adds "AND c.id = chosen course" when a course is chosen
* %%FILTER_STARTTIME:l.timecreated%%, %%FILTER_ENDTIME:l.timecreated%%: add date conditions when a range is chosen
* %%FILTER_NAME:column:LIKE%%: a free-text filter called NAME

Values are always passed as query parameters, never pasted into the SQL.';
$string['sqlbannedword'] = 'The SQL may not contain "{$a}".';
$string['sqlcomments'] = 'Comments (--, /* */ or #) are not allowed.';
$string['sqlempty'] = 'Enter a query.';
$string['sqlmultiple'] = 'Only one statement is allowed (no ";").';
$string['sqlnamedparam'] = 'Named parameters such as {$a} are not allowed; use placeholders like %%COURSEID%%.';
$string['sqlnoprefix'] = 'Write table names in braces, e.g. {user}, not with the prefix.';
$string['sqlnotselect'] = 'The query must start with SELECT or WITH.';
$string['sqlquestionmark'] = 'Question marks are not allowed outside quoted text.';
$string['sqlunterminated'] = 'A quote is not closed.';
$string['sqlwarning'] = 'SQL runs with full access to the database. Anyone who can view a widget using this source sees whatever the query returns, so restrict rows with %%USERID%% or %%COURSEID%% where needed.';
$string['startfrom'] = 'Start from';
$string['statsbackfill'] = 'Days to summarise on the first run';
$string['statsbackfill_desc'] = 'How far back the first run of the task reads the log. Later runs continue from the last day done.';
$string['statsheading'] = 'Activity summary';
$string['statsheading_desc'] = 'The built-in activity reports (active users, course activity, time spent) read a daily summary of the standard log. The "Summarise activity" task builds it each night.';
$string['statssessiontimeout'] = 'Session timeout for time spent';
$string['statssessiontimeout_desc'] = 'Two actions of a user less than this apart count as time spent. A longer gap starts a new visit. Changing this affects only days summarised afterwards.';
$string['suffix'] = 'Unit after the number';
$string['summarynolog'] = 'Activity figures need the standard log, which is not installed.';
$string['summarypending'] = 'Activity figures are being prepared. They are made from the site log each night, so activity widgets may be empty or incomplete until then.';
$string['summaryready'] = 'Activity figures are ready: {$a} day(s) summarised.';
$string['task:buildstats'] = 'Summarise activity for reports';
$string['task:sendschedules'] = 'Send scheduled dashboard emails';
$string['template'] = 'Template';
$string['template:course_overview'] = 'Course overview';
$string['template:course_overview_desc'] = 'For one course: active learners, hours spent, completion rate, grade distribution, progress and time spent per learner.';
$string['template:learner_dashboard'] = 'My learning';
$string['template:learner_dashboard_desc'] = 'For learners, e.g. on the Dashboard page through the block: progress and grades in their own courses.';
$string['template:site_overview'] = 'Site overview';
$string['template:site_overview_desc'] = 'Active users, hours spent, enrolments, busiest courses, completion rates, grade distribution and new accounts across the site.';
$string['theme'] = 'Look';
$string['theme_auto'] = 'As the device is set';
$string['theme_dark'] = 'Dark';
$string['theme_help'] = 'Dark suits a console on a wall screen. "As the device is set" follows the viewer\'s light or dark setting. Charts change their colours to suit.';
$string['theme_light'] = 'Site theme';
$string['title'] = 'Title';
$string['truncated'] = 'Only the first {$a} rows are shown.';
$string['truncatedshort'] = 'Based on the first rows only (limit reached).';
$string['type'] = 'Type';
$string['unknowncolumn'] = 'The source has no column "{$a}".';
$string['viewdetails'] = 'View details';
$string['weekday'] = 'Day of the week';
$string['widget_chart'] = 'Chart';
$string['widget_kpi'] = 'Number tile';
$string['widget_table'] = 'Table';
$string['widget_text'] = 'Text';
$string['widgetactions'] = 'Actions';
$string['widgetactionsfor'] = 'Actions for {$a}';
$string['widgetnote'] = 'About this widget';
$string['widgetnote_help'] = 'A short note shown when viewers press the info icon next to the title, for example how the number is worked out. Leave it empty to show the description of the widget\'s data source.';
$string['widgets'] = 'Widgets';
$string['widgettype'] = 'Widget type';
$string['width'] = 'Width';
