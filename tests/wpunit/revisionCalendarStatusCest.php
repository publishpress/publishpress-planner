<?php

require_once __DIR__ . '/../../common/php/class-module.php';

class revisionCalendarStatusCest
{
    public function scheduledRevisionUsesScheduledStatus(WpunitTester $I)
    {
        $stored_as_pending = (object) [
            'post_status' => 'pending',
            'post_mime_type' => 'future-revision',
        ];

        $I->assertSame('future', PP_Module::revision_calendar_status($stored_as_pending));
        $I->assertNotSame('pending', PP_Module::revision_calendar_display_status($stored_as_pending));

        $stored_as_future = (object) [
            'post_status' => 'future',
            'post_mime_type' => 'future-revision',
        ];

        $I->assertSame('future', PP_Module::revision_calendar_status($stored_as_future));
        $shown = PP_Module::revision_calendar_display_status($stored_as_future);
        $I->assertTrue(in_array($shown, ['future', 'future-revision'], true));

        $compat_status = (object) [
            'post_status' => 'future-revision',
            'post_mime_type' => '',
        ];

        $I->assertSame('future', PP_Module::revision_calendar_status($compat_status));
    }

    public function pendingRevisionKeepsPendingColorStatus(WpunitTester $I)
    {
        $post = (object) [
            'post_status' => 'pending',
            'post_mime_type' => 'pending-revision',
        ];

        $I->assertSame('pending-revision', PP_Module::revision_calendar_status($post));
        $I->assertSame('pending-revision', PP_Module::revision_calendar_display_status($post));
    }

    public function scheduledPostWithLeftoverRevisionMimeStaysScheduled(WpunitTester $I)
    {
        $post = (object) [
            'post_status' => 'future',
            'post_mime_type' => 'pending-revision',
        ];

        $I->assertSame('future', PP_Module::revision_calendar_status($post));
        $I->assertSame('future', PP_Module::revision_calendar_display_status($post));
    }

    public function publishedPostWithStaleRevisionMimeIsNotRecolored(WpunitTester $I)
    {
        $post = (object) [
            'post_status' => 'publish',
            'post_mime_type' => 'future-revision',
        ];

        $I->assertSame('', PP_Module::revision_calendar_status($post));
        $I->assertSame('publish', PP_Module::revision_calendar_display_status($post));
    }

    public function ordinaryPendingPostUsesItsOwnStatus(WpunitTester $I)
    {
        $post = (object) [
            'post_status' => 'pending',
            'post_mime_type' => '',
        ];

        $I->assertSame('', PP_Module::revision_calendar_status($post));
        $I->assertSame('pending', PP_Module::revision_calendar_display_status($post));
    }
}
