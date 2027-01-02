* Fixed `Index::addDocument()` sending response-copied `version`, `if_seq_no`, and `if_primary_term` when `op_type` is `create`, which made Elasticsearch reject the request.
