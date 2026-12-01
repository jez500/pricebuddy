# Log messages

A lot happens behind the scenes in PriceBuddy, this is where you can 
see details of anything that might have gone wrong. This is particularly
useful for when debugging why a product isn't updating or why a notification
didn't get sent.

## Who can see them

Log messages are shared by all users and can include other users' product URLs, so
only admins can view or delete them.

## Log retention

By default logs are kept for 30 days, you can change this in the settings.

When a scrape fails, the log keeps the first 4,000 characters of the page. That is
enough to see a captcha or a block page.
