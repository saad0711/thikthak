# Provider response time (F3)

Provider Comparison shows each provider's **average response time**: how long they take to respond to a job that is offered to them.

A job is offered when the customer posts it for quotes (F5). The clock starts then, and the provider responds by sending their first quotation.

Each first response is stored once in `service_request_provider_responses`, with `made_available_at` and `first_responded_at` both set by the server. A unique key allows one record per job and provider, so a revised quote doesn't change the first response. The records are written by a model event in `AppServiceProvider` when a quotation is created. No page or form writes them, so neither customers nor providers can set the times.

Comparison shows the mean of `first_responded_at − made_available_at` across a provider's responses: in minutes under an hour, otherwise in hours. A provider with no responses yet shows **Not enough response data yet.**
