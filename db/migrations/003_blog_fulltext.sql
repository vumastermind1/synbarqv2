-- Full-text search index for published blog posts

ALTER TABLE blog_posts ADD FULLTEXT KEY ft_blog_search (title, excerpt, body);
