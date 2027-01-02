* Fixed `Index::addDocument()` and `Client::updateDocument()` failing for documents without any fields and for empty upsert data: they are now sent as `{}`.
