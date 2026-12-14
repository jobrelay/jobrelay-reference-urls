=== JobRelay Reference URLs ===
Requires the JobRelay Connector plugin.

What it does
------------
The connector builds job URLs from the job title plus the WordPress post ID,
for example /jobs/sales-manager-4567/. This plugin swaps the post ID for the
job reference, with the timestamp after the last underscore removed:

  Reference ABC123_1765706400  =>  /jobs/sales-manager-abc123/

Only a run of digits after the last underscore is removed, so a reference
without a timestamp (e.g. JOB-77) is used as it is.

- New jobs get the reference URL as soon as JobRelay sends them.
- Updated jobs keep their reference URL (it follows title changes).
- Jobs already on the site are updated in the background, 50 at a time,
  when the plugin is activated. To do them all at once instead, run:
      wp jobrelay-reference-urls update
- Old URLs (ending in the post ID) redirect with a 301 to the new ones,
  using WordPress's built-in old slug redirect.
- The cleaned reference (e.g. ABC123) is saved to its own meta key,
  _jobrelay_clean_reference, for new, updated and existing jobs. The full
  reference the connector stores is not changed. To find a job by it:
      jobrelay_refurl_get_job_by_clean_reference( 'ABC123' )
- Slugs that do not end in the post ID (e.g. edited by hand) are left alone.

Setup
-----
The job reference must be saved by the connector: check "Job reference meta
key" in Settings > JobRelay and that the key is in the meta mappings.

If two jobs end up with the same cleaned reference (e.g. a job reposted with
a new timestamp), WordPress adds -2 to the second URL to keep it unique.

Filters
-------
jobrelay_refurl_clean_reference ( $cleaned, $reference ) - change how the reference is cleaned.
jobrelay_refurl_clean_reference_meta_key ( '_jobrelay_clean_reference' ) - change the meta key,
  or return '' to stop saving it.
jobrelay_refurl_slug ( $new_slug, $old_slug, $post_id, $reference ) - change the final slug,
  e.g. return $reference to use the reference only, without the title.
