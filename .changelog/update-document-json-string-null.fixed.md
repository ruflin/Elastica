* Fixed `Client::updateDocument()` and `Index::updateDocument()` stripping `null` values from `doc`, `upsert`, or `script.params` when another part of the update is passed as a JSON string.
