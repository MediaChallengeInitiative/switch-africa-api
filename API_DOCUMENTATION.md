# Switch Africa API Documentation

## Overview

The Switch Africa API is a high-performance REST API built with Laravel 12 and optimized for African markets. It powers a social newsroom and community platform designed to handle 400M+ users with African infrastructure constraints.

## Table of Contents

1. [Authentication](#authentication)
2. [Rate Limiting](#rate-limiting)
3. [Response Format](#response-format)
4. [Error Handling](#error-handling)
5. [API Endpoints](#api-endpoints)
   - [Authentication](#authentication-endpoints)
   - [Users](#user-endpoints)
   - [Content](#content-endpoints)
   - [Communities](#community-endpoints)
   - [Media](#media-endpoints)
   - [Comments](#comment-endpoints)
6. [Performance Features](#performance-features)
7. [African Market Optimizations](#african-market-optimizations)

## Authentication

The API uses Laravel Sanctum for authentication. All authenticated requests must include a Bearer token in the Authorization header.

```http
Authorization: Bearer {your-token}
```

### Token Expiration
- Access tokens expire after 30 days
- Refresh tokens are automatically managed
- Rate limiting applies to authentication endpoints

## Rate Limiting

| Endpoint Type | Limit | Window |
|---------------|-------|--------|
| Authentication | 5 requests | 1 hour |
| General API | 1000 requests | 1 hour |
| Media Upload | 50 requests | 15 minutes |
| Search | 100 requests | 15 minutes |

## Response Format

All API responses follow a consistent JSON structure:

```json
{
  "data": {},
  "meta": {
    "current_page": 1,
    "per_page": 20,
    "total": 100,
    "last_page": 5
  },
  "links": {
    "self": "https://api.switchafrica.com/v1/endpoint",
    "first": "https://api.switchafrica.com/v1/endpoint?page=1",
    "last": "https://api.switchafrica.com/v1/endpoint?page=5",
    "prev": null,
    "next": "https://api.switchafrica.com/v1/endpoint?page=2"
  }
}
```

## Error Handling

Error responses include detailed information for debugging:

```json
{
  "message": "Validation failed",
  "errors": {
    "email": ["The email field is required."],
    "password": ["Password must be at least 8 characters."]
  },
  "error_code": "VALIDATION_ERROR",
  "timestamp": "2025-10-16T12:00:00Z"
}
```

### HTTP Status Codes

| Code | Meaning |
|------|---------|
| 200 | OK |
| 201 | Created |
| 400 | Bad Request |
| 401 | Unauthorized |
| 403 | Forbidden |
| 404 | Not Found |
| 422 | Validation Error |
| 429 | Too Many Requests |
| 500 | Internal Server Error |

## API Endpoints

### Authentication Endpoints

#### POST /api/v1/auth/register
Register a new user account.

**Request Body:**
```json
{
  "name": "John Doe",
  "email": "john@example.com",
  "phone": "+256701234567",
  "password": "SecurePass123!",
  "password_confirmation": "SecurePass123!",
  "country_code": "UG",
  "language": "en",
  "timezone": "Africa/Kampala",
  "terms_accepted": true,
  "marketing_consent": false
}
```

**Response:**
```json
{
  "message": "Registration successful",
  "data": {
    "user": {
      "id": 1,
      "name": "John Doe",
      "email": "john@example.com",
      "country_code": "UG",
      "language": "en"
    },
    "token": "1|abc123...",
    "token_type": "Bearer",
    "expires_at": "2025-11-15T12:00:00Z"
  }
}
```

#### POST /api/v1/auth/login
Authenticate user and return access token.

**Request Body:**
```json
{
  "login": "john@example.com",
  "password": "SecurePass123!",
  "remember": true,
  "device_name": "iPhone 15"
}
```

#### GET /api/v1/auth/user
Get current authenticated user information.

#### POST /api/v1/auth/logout
Logout and revoke current access token.

#### POST /api/v1/auth/change-password
Change user password.

**Request Body:**
```json
{
  "current_password": "OldPass123!",
  "password": "NewPass123!",
  "password_confirmation": "NewPass123!"
}
```

### User Endpoints

#### GET /api/v1/users
Get paginated list of users.

**Query Parameters:**
- `per_page` (int, 1-100): Number of users per page (default: 20)
- `search` (string): Search term for name/email
- `country` (string): Filter by country code
- `verified` (boolean): Filter by verification status
- `sort` (string): Sort field (name, created_at, last_active_at)
- `direction` (string): Sort direction (asc, desc)

#### GET /api/v1/users/{id}
Get specific user by ID.

**Response:**
```json
{
  "data": {
    "id": 1,
    "name": "John Doe",
    "avatar_url": "https://cdn.switchafrica.com/avatars/john.jpg",
    "country_code": "UG",
    "language": "en",
    "is_active": true,
    "last_active_at": "2025-10-16T12:00:00Z",
    "profile": {
      "display_name": "John Doe",
      "bio": "Tech enthusiast from Uganda",
      "location": "Kampala, Uganda",
      "occupation": "Software Developer",
      "is_verified": true,
      "completion_percentage": 85
    },
    "communities": [],
    "published_content": [],
    "meta": {
      "is_owner": false,
      "is_public_profile": true,
      "member_since": "2025-01-15"
    }
  }
}
```

#### PUT /api/v1/users/profile
Update authenticated user's profile.

#### POST /api/v1/users/deactivate
Deactivate user account.

#### GET /api/v1/users/{id}/stats
Get user statistics (only for owner or admin).

#### GET /api/v1/users/search
Search users by name, skills, or location.

#### GET /api/v1/users/by-location
Get users filtered by location.

### Content Endpoints

#### GET /api/v1/content
Get paginated list of content.

**Query Parameters:**
- `per_page` (int, 1-100): Items per page
- `type` (string): Content type (article, news, opinion, interview, video, podcast, photo)
- `community_id` (int): Filter by community
- `user_id` (int): Filter by author
- `country` (string): Filter by author's country
- `featured` (boolean): Filter featured content
- `premium` (boolean): Filter premium content
- `tags` (array): Filter by tags
- `sort` (string): Sort field (published_at, view_count, like_count, share_count)
- `direction` (string): Sort direction
- `search` (string): Search term

#### POST /api/v1/content
Create new content.

**Request Body:**
```json
{
  "title": "The Future of Tech in Africa",
  "body": "Content body here...",
  "excerpt": "Brief summary...",
  "type": "article",
  "status": "published",
  "is_featured": false,
  "is_premium": false,
  "community_id": 1,
  "tags": ["technology", "africa", "innovation"],
  "featured_image_url": "https://example.com/image.jpg",
  "metadata": {
    "reading_time": 5,
    "language": "en",
    "location": "Lagos, Nigeria"
  }
}
```

#### GET /api/v1/content/{slug}
Get specific content by slug.

**Response:**
```json
{
  "data": {
    "id": 1,
    "title": "The Future of Tech in Africa",
    "slug": "future-tech-africa",
    "excerpt": "Brief summary...",
    "body": "Full content body...",
    "type": "article",
    "is_featured": true,
    "view_count": 1250,
    "like_count": 89,
    "share_count": 23,
    "author": {
      "id": 1,
      "name": "John Doe",
      "avatar_url": "https://cdn.switchafrica.com/avatars/john.jpg",
      "is_verified": true
    },
    "community": {
      "id": 1,
      "name": "Tech Innovation",
      "slug": "tech-innovation"
    },
    "media": [],
    "tags": ["technology", "africa"],
    "reading_time": 5,
    "engagement_score": 7.12,
    "published_at": "2025-10-16T12:00:00Z",
    "meta": {
      "is_author": false,
      "word_count": 1000,
      "has_media": false
    }
  }
}
```

#### PUT /api/v1/content/{id}
Update content (author or admin only).

#### DELETE /api/v1/content/{id}
Delete content (author or admin only).

#### GET /api/v1/content/trending
Get trending content.

#### GET /api/v1/content/featured
Get featured content.

#### GET /api/v1/content/search
Search content by query.

#### POST /api/v1/content/{id}/like
Like/unlike content.

#### POST /api/v1/content/{id}/share
Share content and increment share count.

### Community Endpoints

#### GET /api/v1/communities
Get paginated list of communities.

**Query Parameters:**
- `per_page` (int): Items per page
- `category` (string): Filter by category
- `country` (string): Filter by country focus
- `featured` (boolean): Filter featured communities
- `search` (string): Search term

#### POST /api/v1/communities
Create new community.

**Request Body:**
```json
{
  "name": "Tech Innovators Uganda",
  "description": "A community for tech enthusiasts in Uganda",
  "category": "technology",
  "membership_type": "open",
  "is_public": true,
  "country_focus": ["UG"],
  "tags": ["technology", "innovation", "uganda"],
  "rules": ["Be respectful", "No spam"],
  "website": "https://techinnovators.ug"
}
```

#### GET /api/v1/communities/{slug}
Get specific community by slug.

#### PUT /api/v1/communities/{id}
Update community (admin only).

#### DELETE /api/v1/communities/{id}
Delete community (admin only).

#### POST /api/v1/communities/{id}/join
Join community.

#### POST /api/v1/communities/{id}/leave
Leave community.

#### GET /api/v1/communities/{id}/members
Get community members.

#### PUT /api/v1/communities/{id}/members/{userId}
Update member role (moderator/admin only).

### Media Endpoints

#### POST /api/v1/media/upload
Upload media file.

**Request (multipart/form-data):**
```
file: [binary data]
title: "Image title"
alt_text: "Alternative text"
caption: "Image caption"
```

#### GET /api/v1/media/{id}
Get media file information.

#### GET /api/v1/media/{id}/download
Download media file.

#### DELETE /api/v1/media/{id}
Delete media file (owner only).

### Comment Endpoints

#### GET /api/v1/content/{contentId}/comments
Get comments for content.

#### POST /api/v1/content/{contentId}/comments
Create new comment.

**Request Body:**
```json
{
  "body": "Great article! Thanks for sharing.",
  "parent_id": null
}
```

#### PUT /api/v1/comments/{id}
Update comment (author only).

#### DELETE /api/v1/comments/{id}
Delete comment (author or moderator).

#### POST /api/v1/comments/{id}/like
Like/unlike comment.

#### GET /api/v1/comments/{id}/replies
Get comment replies.

## Performance Features

### Caching Strategy
- **Redis Integration**: All resources cached with strategic TTL
- **Cache Tags**: Efficient cache invalidation
- **Query Optimization**: Eager loading prevents N+1 queries
- **CDN Integration**: Static assets served from CDN

### Database Optimization
- **Composite Indexes**: Optimized for common query patterns
- **Full-Text Search**: MySQL 8.0+ search capabilities
- **JSON Indexing**: Efficient querying of JSON columns
- **Pagination**: Cursor-based pagination for large datasets

### API Optimizations
- **Laravel Octane**: Swoole integration for maximum performance
- **Queue Processing**: Heavy operations processed asynchronously
- **Response Compression**: Gzip compression enabled
- **Resource Optimization**: Conditional field loading

## African Market Optimizations

### Localization
- **Multi-Language Support**: English, French, Arabic, Swahili, Portuguese, Spanish, Amharic, Hausa, Yoruba, Igbo, Zulu, Afrikaans
- **Country-Specific Features**: 54 African countries supported
- **Timezone Handling**: African timezone support
- **Currency Support**: Multi-currency support for payments

### Connectivity Optimizations
- **Offline Support**: Progressive Web App capabilities
- **Data Compression**: Minimal payload sizes
- **CDN Distribution**: African CDN nodes
- **Adaptive Loading**: Content quality based on connection speed

### Mobile Money Integration
- **Payment Providers**: MTN Mobile Money, Airtel Money, M-Pesa, Orange Money
- **Multi-Currency**: Support for major African currencies
- **Transaction Tracking**: Comprehensive payment history
- **Fraud Prevention**: Advanced security measures

### Infrastructure
- **African Servers**: Deployed across multiple African regions
- **Load Balancing**: Distributed across data centers
- **Monitoring**: Real-time performance monitoring
- **Backup Strategy**: Multi-region backup and recovery

## SDK and Libraries

### Official SDKs
- **JavaScript/TypeScript**: npm package available
- **PHP**: Composer package for Laravel integration
- **React Native**: Mobile app development
- **Flutter**: Cross-platform mobile development

### Third-Party Integrations
- **Social Media**: Facebook, Twitter, LinkedIn, Instagram
- **Analytics**: Google Analytics, Mixpanel
- **Monitoring**: Sentry, New Relic
- **CDN**: Cloudflare, AWS CloudFront

## Security

### Authentication & Authorization
- **Laravel Sanctum**: Token-based authentication
- **Role-Based Access**: Granular permissions
- **Rate Limiting**: Prevent abuse
- **CORS**: Proper cross-origin configuration

### Data Protection
- **Encryption**: Data encrypted at rest and in transit
- **Privacy Controls**: User data privacy settings
- **GDPR Compliance**: European data protection compliance
- **Audit Logging**: Comprehensive activity logs

### API Security
- **Input Validation**: Comprehensive request validation
- **XSS Protection**: Cross-site scripting prevention
- **CSRF Protection**: Cross-site request forgery prevention
- **Content Security Policy**: Strict CSP headers

## Monitoring and Analytics

### Performance Monitoring
- **Response Times**: Real-time API response monitoring
- **Error Tracking**: Comprehensive error logging
- **Usage Analytics**: API endpoint usage statistics
- **Resource Utilization**: Server resource monitoring

### Business Metrics
- **User Engagement**: Content interaction metrics
- **Community Growth**: Member and content growth tracking
- **Content Performance**: Trending and engagement analysis
- **Revenue Tracking**: Payment and subscription metrics

## Support and Contact

### Technical Support
- **Documentation**: Comprehensive API documentation
- **Code Examples**: Implementation examples
- **Postman Collection**: Ready-to-use API collection
- **Developer Forum**: Community support

### Contact Information
- **Email**: api-support@switchafrica.com
- **Slack**: #api-support channel
- **GitHub**: Issue tracking and feature requests
- **Documentation**: https://docs.switchafrica.com

## Changelog

### Version 1.0.0 (October 2025)
- Initial API release
- User authentication and profiles
- Content management system
- Community features
- Media upload and management
- Comment system
- African market optimizations
- Mobile money integration
- Performance optimizations
- Comprehensive documentation

---

*This documentation is maintained and updated regularly. For the latest information, please visit our developer portal at https://developers.switchafrica.com*