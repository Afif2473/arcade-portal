<script setup>
import { RouterLink } from 'vue-router';

defineProps({
  game: { type: Object, required: true },
});
</script>

<template>
  <div class="card game-card">
    <img
      v-if="game.thumbnail_url"
      :src="game.thumbnail_url"
      :alt="game.title"
      class="game-thumb"
      loading="lazy"
    />
    <div class="game-card-body">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <h3 class="mb-0">{{ game.title }}</h3>
        <span class="badge-ratio">{{ game.aspect_ratio || '16:9' }}</span>
      </div>
      <p class="game-desc">{{ game.short_description || 'Instant browser game.' }}</p>
      <div class="game-footer">
        <span class="text-muted small">By {{ game.developer?.username || 'Creator' }}</span>
        <RouterLink :to="`/games/${game.slug}`" class="btn btn-primary btn-sm">
          Play Now
        </RouterLink>
      </div>
    </div>
  </div>
</template>

<style scoped>
.game-card {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  transition: transform 0.15s ease, border-color 0.15s ease;
}

.game-card:hover {
  transform: translateY(-2px);
  border-color: var(--accent);
}

.game-thumb {
  width: 100%;
  aspect-ratio: 16 / 9;
  object-fit: cover;
  display: block;
  border-bottom: 1px solid var(--border-subtle);
}

.game-card-body {
  flex: 1;                 /* fill the space left under the image */
  padding: 1.5rem;
  display: flex;
  flex-direction: column;
}

.game-desc {
  flex-grow: 1;
  font-size: 0.9rem;
  line-height: 1.5;
  margin-bottom: 1.25rem;
}

.game-footer {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding-top: 1rem;
  border-top: 1px solid var(--border-subtle);
}

.badge-ratio {
  font-size: 0.75rem;
  padding: 0.2rem 0.5rem;
  background: var(--surface-raised);
  border-radius: var(--radius-sm);
  color: var(--text-muted);
}
</style>