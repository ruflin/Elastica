* `MoreLikeThis` no longer sends `_source`, which Elasticsearch rejects, when a single `Document` or raw document definition has an empty source; it is sent as an empty `doc` object.
