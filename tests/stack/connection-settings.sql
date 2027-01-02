SELECT DATABASE() AS db, @@character_set_client AS client, @@character_set_connection AS connection,
       @@character_set_results AS results, @@collation_connection AS collation, @@sql_mode AS sql_mode, @@time_zone AS time_zone
