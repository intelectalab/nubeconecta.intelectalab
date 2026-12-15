import { toQuery, type HttpClient } from './http';
import type { CursorPage, ListParams } from './customers';

export type BlogStatus = 'draft' | 'published';
export interface BlogPost {
  id: string; organization_id: string; brand_id: string | null; locale: string;
  author_name: string; title: string; slug: string; excerpt: string | null; body: string;
  cover_image_url: string | null; status: BlogStatus; published_at: string | null;
  meta_title: string | null; meta_description: string | null; created_at: string; updated_at: string;
  brand?: { id: string; name: string } | null;
}
export interface BlogPostInput {
  title: string; slug: string; author_name: string; body: string; excerpt?: string | null; cover_image_url?: string | null;
  status?: BlogStatus; published_at?: string | null; meta_title?: string | null; meta_description?: string | null; brand_id?: string | null;
}
export interface BlogPostFilters { status?: BlogStatus | ''; }

interface Envelope<T> { data: T }
const enc = encodeURIComponent;

/** Blog de la web comercial (admin). Las entradas publicadas se muestran en /blog. */
export function createBlogApi(http: HttpClient) {
  return {
    posts: {
      list: (params: ListParams & { filter?: BlogPostFilters } = {}) =>
        http.get<CursorPage<BlogPost>>(`/api/v1/admin/blog-posts${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, 'filter[status]': params.filter?.status || undefined })}`),
      get: (id: string) => http.get<Envelope<BlogPost>>(`/api/v1/admin/blog-posts/${enc(id)}`).then((r) => r.data),
      create: (input: BlogPostInput) => http.post<Envelope<BlogPost>>('/api/v1/admin/blog-posts', input).then((r) => r.data),
      update: (id: string, input: Partial<BlogPostInput>) => http.patch<Envelope<BlogPost>>(`/api/v1/admin/blog-posts/${enc(id)}`, input).then((r) => r.data),
      remove: (id: string) => http.delete<void>(`/api/v1/admin/blog-posts/${enc(id)}`),
    },
  };
}
