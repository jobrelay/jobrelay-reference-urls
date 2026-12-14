# JobRelay Reference URLs

A companion plugin for the [JobRelay Connector](https://jobrelay.io). It uses the job reference instead of the WordPress post ID at the end of job URLs.

| Before | After |
| --- | --- |
| `/jobs/sales-manager-4567/` | `/jobs/sales-manager-abc123/` |

Any timestamp after the last underscore in the reference is removed, so `ABC123_1765706400` becomes `abc123`. A reference without a timestamp, such as `JOB-77`, is used as it is.

## Install

Download the zip from the [latest release](https://github.com/jobrelay/jobrelay-reference-urls/releases/latest), then go to **Plugins > Add New Plugin > Upload Plugin** in WordPress and activate it. The JobRelay Connector must be active, with the job reference saved to a meta key (**Settings > JobRelay > Job reference meta key**).

## What it does

- New jobs get the reference URL as soon as JobRelay sends them.
- Updated jobs keep their reference URL, and it follows title changes.
- Jobs already on the site are updated in the background, 50 at a time, when the plugin is activated. To do them all at once, run `wp jobrelay-reference-urls update`.
- Old post ID URLs 301 redirect to the new ones, using WordPress's built-in old slug redirect.
- Slugs that don't end in the post ID (for example ones edited by hand) are left alone.
- The reference without the timestamp is saved to `_jobrelay_clean_reference`. The full reference the connector stores is not changed.

## Hooks and functions

| Hook or function | What it does |
| --- | --- |
| `jobrelay_refurl_clean_reference` (filter) | Change how the timestamp is removed. Args: `$cleaned`, `$reference`. |
| `jobrelay_refurl_slug` (filter) | Change the final slug. Args: `$new_slug`, `$slug`, `$post_id`, `$reference`. Return `$reference` to drop the title. |
| `jobrelay_refurl_clean_reference_meta_key` (filter) | Change the clean reference meta key, or return `''` to stop saving it. |
| `jobrelay_refurl_get_job_by_clean_reference( $ref )` | Returns the ID of the published job with that clean reference, or 0. |
| `wp jobrelay-reference-urls update` | Updates the URLs and clean references of all existing jobs. |

If two jobs end up with the same clean reference (for example a job reposted with a new timestamp), WordPress adds `-2` to the second URL.
