# Domain Event Dispatch

This note explains what makes `Simple_Domain_Event_Dispatcher` process domain events.

In short: a **successful repository save** triggers it. Nothing runs it in the background. There is no queue, no cron job and no WordPress hook.

## Flow

1. **The entity records the event.** Domain methods on entities that implement `Records_Events_Interface` (for example `Fixture`, `Invoice` and tournament entries) record events such as `Fixture_Result_Finalized_Event` or `Invoice_Issued_Event`. At this point the events are only held in memory on the entity.
2. **The repository saves the entity.** Once the database write succeeds (`false !== $result`, or an insert id was returned), the repository calls `dispatch_events( $entity )` from the `Dispatches_Recorded_Events` trait (`src/php/Repositories/Concerns/Dispatches_Recorded_Events.php`).
3. **`dispatch_events()` pulls the events.** It calls `pull_domain_events()`, which also empties the entity's list so that each event is sent only once. It then passes the events to `dispatch_all()`.
4. **`dispatch_all()` calls `dispatch()` for each event.** `Simple_Domain_Event_Dispatcher` (`src/php/Infrastructure/Events/`) calls every listener subscribed to the event's class name. It then calls the listeners subscribed to `get_event_name()`, if that name is different from the class name.
5. **The listeners run.**

```
Entity::record event  →  Repository::save()  →  dispatch_events()  →  dispatch_all()  →  listeners
```

## Repositories that dispatch events

| Repository | Calls `dispatch_events()` after |
|---|---|
| `Fixture_Repository` | save/update |
| `Invoice_Repository` | insert and update |
| `Tournament_Entry_Repository` | insert and update |

## Where listeners are registered

Listeners are attached with `$dispatcher->subscribe( Event::class, $listener )` in the service providers when the container is built:

- `Fixture_Service_Provider`: result finalized, recorded and scheduled; notifications; result errors.
- `Competition_Service_Provider`: tournament and competition entries, withdrawals, partner removal.
- `Core_Service_Provider`: `Invoice_Issued_Event`.

## Pitfalls

- **Listeners run synchronously, in the same request**, straight after the database write. A slow listener (sending email, for example) slows down the save. An exception thrown in a listener reaches the code that called the save.
- **Events are silently dropped** if the entity is saved through a repository that does not use the trait, or whose `$dispatcher` is `null`. Events are also never sent if the entity is not saved at all.
- **`Wp_Event_Dispatcher` is separate.** `Infrastructure/Wordpress/Wp_Event_Dispatcher` only wraps WordPress `do_action()`. It runs only when code calls it directly and has nothing to do with domain event dispatch.
