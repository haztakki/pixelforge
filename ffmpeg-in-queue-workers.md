# FFmpeg in Laravel Cloud

I read about you looking to use ffmpeg in queue workers, and that it doesn't work on Vapor or Laravel Cloud. It got me curious, so I had a look into it myself. Here's what I found.

## Laravel Cloud

Cloud actually supports ffmpeg now. They added it as a build add-on on 1 December 2026, on the Growth plan and up.

There are some limits that could get in the way... On the cheaper workers, jobs get cut off after 90 seconds, which isn't much for video. The disk space you get is tied to how much memory you pay for, so big files mean bigger workers. You would also be stuck with their version of ffmpeg.

For small stuff like thumbnails it'd probably be fine. For proper video work I think you'd hit those limits pretty quickly.

## Laravel Vapor

Vapor runs everything on AWS Lambda, which stops any job after 15 minutes. That's a hard limit, so long videos would have to be chopped up into smaller jobs.

## Wrapping up

It's definitely an interesting problem, and one I'd enjoy digging into further. Happy to chat through any of it.
