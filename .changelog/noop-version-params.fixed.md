* Fixed `AbstractUpdateAction::setVersionParams()` copying unassigned version metadata (`_version < 0`, `_seq_no < 0`, `_primary_term <= 0`) from Elasticsearch responses such as `noop` updates.
