* Fixed bulk updates sending response-copied `if_seq_no`/`if_primary_term` alongside `upsert`, `doc_as_upsert`, `scripted_upsert`, or `retry_on_conflict`, which made Elasticsearch reject the request.
