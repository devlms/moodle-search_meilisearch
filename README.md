# Meilisearch for Moodle global search (search_meilisearch)

Runs Moodle's global search on [Meilisearch](https://www.meilisearch.com), the open source search engine: one small binary or Docker container, typo-tolerant, fast. An alternative to Solr or Elasticsearch for schools that want better search than Moodle's database engine without running a Java stack.

## Set it up

1. Run Meilisearch with a master key, for example `docker run -d -p 127.0.0.1:7700:7700 -e MEILI_MASTER_KEY='a-long-random-key' -v meili_data:/meili_data getmeili/meilisearch:v1.57.0`.
2. Site administration > Plugins > Search > Meilisearch: enter the server URL (`http://127.0.0.1:7700`), the API key, and an index name (one per Moodle site sharing the server).
3. Site administration > Plugins > Search > Manage global search: choose **Meilisearch** as the search engine, enable global search, and index (the "Global search indexing" scheduled task does it).

## Good to know

- Search results are checked against Moodle permissions like every other engine: Meilisearch narrows by the contexts a user can reach, and Moodle checks each result before showing it.
- Searches forgive small typos, keep words in double quotes together ("cell wall"), and leave out words with a minus sign (plants -night).
- The plugin creates the index with Moodle's document id as the primary key and sets which fields are searchable and filterable.
- Meilisearch processes new documents in the background, usually within a second.
- Deleting a course or an activity removes its documents.
- Files are not indexed, only text.
- The server URL can be on 127.0.0.1 or a private network: only site administrators can set it, so the plugin does not apply Moodle's blocked hosts list to it (core's Solr engine does not either). Use a master key on any server another machine can reach.

Moodle 4.5 to 5.3, Meilisearch 1.x (tested on v1.57.0). Built by DevLMS: https://devlms.com
