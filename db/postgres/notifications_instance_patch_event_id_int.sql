ALTER TABLE notifications_instance
  ALTER ni_event_id TYPE INT USING ni_event_id::INT;
