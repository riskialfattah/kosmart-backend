
-- Relasi tabel untuk database testing PreloMart

ALTER TABLE public.products
    ADD CONSTRAINT products_user_fk
    FOREIGN KEY (user_id) REFERENCES public.users(id)
    ON DELETE CASCADE;

ALTER TABLE public.products
    ADD CONSTRAINT products_category_fk
    FOREIGN KEY (category_id) REFERENCES public.categories(id)
    ON DELETE RESTRICT;

ALTER TABLE public.product_images
    ADD CONSTRAINT product_images_product_fk
    FOREIGN KEY (product_id) REFERENCES public.products(id)
    ON DELETE CASCADE;

ALTER TABLE public.favorites
    ADD CONSTRAINT favorites_user_fk
    FOREIGN KEY (user_id) REFERENCES public.users(id)
    ON DELETE CASCADE;

ALTER TABLE public.favorites
    ADD CONSTRAINT favorites_product_fk
    FOREIGN KEY (product_id) REFERENCES public.products(id)
    ON DELETE CASCADE;

ALTER TABLE public.messages
    ADD CONSTRAINT messages_sender_fk
    FOREIGN KEY (sender_id) REFERENCES public.users(id)
    ON DELETE CASCADE;

ALTER TABLE public.messages
    ADD CONSTRAINT messages_receiver_fk
    FOREIGN KEY (receiver_id) REFERENCES public.users(id)
    ON DELETE CASCADE;

ALTER TABLE public.messages
    ADD CONSTRAINT messages_product_fk
    FOREIGN KEY (product_id) REFERENCES public.products(id)
    ON DELETE CASCADE;

ALTER TABLE public.ratings
    ADD CONSTRAINT ratings_product_fk
    FOREIGN KEY (product_id) REFERENCES public.products(id)
    ON DELETE CASCADE;

ALTER TABLE public.ratings
    ADD CONSTRAINT ratings_reviewer_fk
    FOREIGN KEY (reviewer_id) REFERENCES public.users(id)
    ON DELETE CASCADE;

ALTER TABLE public.ratings
    ADD CONSTRAINT ratings_seller_fk
    FOREIGN KEY (seller_id) REFERENCES public.users(id)
    ON DELETE CASCADE;

ALTER TABLE public.reports
    ADD CONSTRAINT reports_product_fk
    FOREIGN KEY (product_id) REFERENCES public.products(id)
    ON DELETE CASCADE;

ALTER TABLE public.reports
    ADD CONSTRAINT reports_reporter_fk
    FOREIGN KEY (reporter_id) REFERENCES public.users(id)
    ON DELETE CASCADE;

ALTER TABLE public.wanted_items
    ADD CONSTRAINT wanted_items_user_fk
    FOREIGN KEY (user_id) REFERENCES public.users(id)
    ON DELETE CASCADE;

ALTER TABLE public.cod_proposals
    ADD CONSTRAINT cod_proposals_product_fk
    FOREIGN KEY (product_id) REFERENCES public.products(id)
    ON DELETE CASCADE;

ALTER TABLE public.cod_proposals
    ADD CONSTRAINT cod_proposals_proposer_fk
    FOREIGN KEY (proposer_id) REFERENCES public.users(id)
    ON DELETE CASCADE;

ALTER TABLE public.cod_proposals
    ADD CONSTRAINT cod_proposals_receiver_fk
    FOREIGN KEY (receiver_id) REFERENCES public.users(id)
    ON DELETE CASCADE;
