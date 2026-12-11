<?php

namespace lib\Notifications;

use PublishPress\Notifications\Workflow\ClearByDate;
use WpunitTester;

class ClearByDateCest
{
    public function deletesWorkflowsInTheDateRangeOnly(WpunitTester $I)
    {
        $before = $this->insertWorkflow('before range', '2099-03-14 23:59:59');
        $start = $this->insertWorkflow('range start', '2099-03-15 00:00:00');
        $middle = $this->insertWorkflow('range middle', '2099-03-20 08:30:00', 'trash');
        $end = $this->insertWorkflow('range end', '2099-03-31 23:59:59');
        $after = $this->insertWorkflow('after range', '2099-04-01 00:00:00');
        $content = wp_insert_post(
            [
                'post_type' => 'post',
                'post_status' => 'publish',
                'post_title' => 'content in range',
                'post_date' => '2099-03-20 08:30:00',
                'post_date_gmt' => '2099-03-20 08:30:00',
            ]
        );
        $logId = wp_insert_comment(
            [
                'comment_post_ID' => $content,
                'comment_content' => 'sent notification',
                'comment_type' => ClearByDate::LOG_COMMENT_TYPE,
                'comment_approved' => 'active',
            ]
        );
        $attachedLogId = wp_insert_comment(
            [
                'comment_post_ID' => $middle,
                'comment_content' => 'log stored on the workflow',
                'comment_type' => ClearByDate::LOG_COMMENT_TYPE,
                'comment_approved' => 'active',
            ]
        );
        update_user_meta(1, 'psppno_workflow_channel_' . $middle, 'email');

        $result = ClearByDate::clear('2099-03-15', '2099-03-31');

        $I->assertIsArray($result);
        $I->assertSame(3, $result['deleted']);
        $I->assertSame(0, $result['remaining']);
        $I->assertNotNull(get_post($before));
        $I->assertNull(get_post($start));
        $I->assertNull(get_post($middle));
        $I->assertNull(get_post($end));
        $I->assertNotNull(get_post($after));
        $I->assertNotNull(get_post($content));
        $log = get_comment($logId);
        $attachedLog = get_comment($attachedLogId);
        $I->assertNotNull($log);
        $I->assertSame((int) $content, (int) $log->comment_post_ID);
        $I->assertNotNull($attachedLog);
        $I->assertSame(0, (int) $attachedLog->comment_post_ID);
        $I->assertSame('', get_user_meta(1, 'psppno_workflow_channel_' . $middle, true));
    }

    public function rejectsAnInvalidRangeWithoutDeleting(WpunitTester $I)
    {
        $workflow = $this->insertWorkflow('kept', '2099-05-20 08:30:00');

        $reversed = ClearByDate::clear('2099-05-30', '2099-05-01');
        $impossible = ClearByDate::clear('2099-02-31', '2099-03-01');

        $I->assertInstanceOf(\WP_Error::class, $reversed);
        $I->assertSame('invalid-date-range', $reversed->get_error_code());
        $I->assertInstanceOf(\WP_Error::class, $impossible);
        $I->assertNotNull(get_post($workflow));
    }

    /**
     * @param string $title
     * @param string $date
     * @param string $status
     *
     * @return int
     */
    private function insertWorkflow($title, $date, $status = 'publish')
    {
        return wp_insert_post(
            [
                'post_type' => 'psppnotif_workflow',
                'post_status' => $status,
                'post_title' => $title,
                'post_date' => $date,
                'post_date_gmt' => $date,
            ]
        );
    }
}
