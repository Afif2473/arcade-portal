<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import apiClient from '../api/client';
import { useGameBridge } from '../composables/useGameBridge';
import { GAME_CATEGORIES } from '../constants/categories';

const categoryName = computed(() =>
  GAME_CATEGORIES.find((c) => c.slug === game.value?.category)?.name
);

const route = useRoute();
const slug = route.params.slug;

const game = ref(null);
const leaderboard = ref([]);
const loading = ref(true);
const iframeRef = ref(null);
const recentScoreNotice = ref(null);

const gameLaunchUrl = computed(() =>
  game.value?.active_version?.launch_url
    ?? `${import.meta.env.VITE_GAME_CDN_ORIGIN}/index.html`
);

const aspectRatioClass = computed(() => {
  switch (game.value?.aspect_ratio) {
    case '4:3': return 'ratio-4x3';
    case '9:16': return 'ratio-9x16';
    default: return 'ratio-16x9';
  }
});

async function fetchGameData() {
  try {
    const res = await apiClient.get(`/games/${slug}`);
    game.value = res.data;
    await fetchLeaderboard();
  } catch (err) {
    console.error('Failed to load game details:', err);
  } finally {
    loading.value = false;
  }
}

async function fetchLeaderboard() {
  try {
    const res = await apiClient.get(`/games/${slug}/leaderboard`);
    leaderboard.value = res.data.data || [];
  } catch (err) {
    console.error('Failed to load leaderboard:', err);
  }
}

useGameBridge({
  iframeRef,
  game: computed(() => game.value || { slug }),
  onScoreSubmitted: (result) => {
    recentScoreNotice.value = result;
    fetchLeaderboard();
  },
});

function toggleFullscreen() {
  if (iframeRef.value?.requestFullscreen) {
    iframeRef.value.requestFullscreen();
  }
}

function reloadGame() {
  if (iframeRef.value) {
    iframeRef.value.src = iframeRef.value.src;
  }
}

onMounted(() => {
  fetchGameData();
});
</script>

<template>
  <div v-if="loading" class="empty-state">
    Loading...
  </div>

  <div v-else-if="!game" class="empty-state">
    Game not found.
  </div>

  <div v-else class="game-view">
    <!-- Header -->
    <div class="game-header">
      <div>
        <h1>{{ game.title }}</h1>
        <span class="muted">Version {{ game.active_version?.version || 1 }}</span>
      </div>
      <div class="header-actions">
        <button class="btn btn-secondary" @click="reloadGame" title="Reload">
          <i class="bi bi-arrow-clockwise"></i> Reload
        </button>
        <button class="btn btn-secondary" @click="toggleFullscreen" title="Fullscreen">
          <i class="bi bi-arrows-fullscreen"></i> Fullscreen
        </button>
      </div>
    </div>

    <!-- Viewport -->
    <div class="viewport-frame card">
      <div class="ratio" :class="aspectRatioClass">
        <iframe
          ref="iframeRef"
          :src="gameLaunchUrl"
          sandbox="allow-scripts allow-same-origin allow-pointer-lock"
          allow="autoplay; fullscreen; gamepad"
          class="w-100 h-100 border-0"
        ></iframe>
      </div>
    </div>

    <!-- Recent Score Submission Notice -->
    <div v-if="recentScoreNotice" class="score-notice">
      <span>Score submitted: {{ recentScoreNotice.score }} (Rank #{{ recentScoreNotice.rank }})</span>
    </div>

    <!-- Details & Leaderboard -->
    <div class="game-info-grid">
      <section class="card info-card">
        <h2 class="info-title">About</h2>
        <div class="info-meta">
          <span class="text-muted small">By {{ game.developer?.username || 'Creator' }}</span>
          <span v-if="categoryName" class="badge-category">{{ categoryName }}</span>
        </div>
        <p class="info-text">
          {{ game.description || game.short_description || 'No description provided.' }}
        </p>
      </section>

      <section class="card info-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2 class="info-title mb-0">Leaderboard</h2>
          <span v-if="leaderboard.length" class="text-muted small">Top {{ leaderboard.length }}</span>
        </div>

        <div v-if="leaderboard.length === 0" class="lb-empty">
          <i class="bi bi-trophy"></i>
          <p class="mb-0">No scores yet. Be the first!</p>
        </div>

        <ol v-else class="lb-list">
          <li v-for="(entry, index) in leaderboard" :key="entry.user.id" class="lb-row">
            <span class="lb-rank" :class="`lb-rank-${index + 1}`">{{ index + 1 }}</span>
            <span class="lb-name">{{ entry.user.username }}</span>
            <span class="lb-score">{{ entry.best_score.toLocaleString() }}</span>
          </li>
        </ol>
      </section>
    </div>
  </div>
</template>

<style scoped>
.game-view {
  max-width: 1000px;
  margin: 0 auto;
}

.game-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  margin-bottom: var(--sp-16);
}

.header-actions {
  display: flex;
  gap: var(--sp-8);
}

.viewport-frame {
  margin-bottom: var(--sp-24);
  background-color: #000 !important;
  overflow: hidden;
}

.score-notice {
  background-color: var(--surface);
  border: 1px solid var(--border);
  padding: var(--sp-8) var(--sp-16);
  margin-bottom: var(--sp-24);
  font-size: var(--fs-13);
  color: var(--text);
}

.game-info-grid {
  display: grid;
  grid-template-columns: 3fr 2fr;   /* About wider, Leaderboard narrower */
  gap: 1rem;
  align-items: start;               /* cards don't stretch to equal height */
}

.info-card {
  padding: 1.5rem !important;
}

.info-title {
  font-size: 1.1rem;
  font-weight: 700;
  margin-bottom: 0.75rem;
}

.info-meta {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.75rem;
}

.badge-category {
  background: var(--accent-light);
  color: #38bdf8;
  font-size: 0.75rem;
  font-weight: 600;
  padding: 0.2rem 0.6rem;
  border-radius: var(--radius-pill);
}

.info-text {
  color: var(--text-muted);
  line-height: 1.6;
  margin: 0;
  white-space: pre-line;            /* keep the developer's line breaks */
}

.lb-empty {
  text-align: center;
  padding: 1.5rem 0;
  color: var(--text-muted);
}

.lb-empty i {
  display: block;
  font-size: 1.75rem;
  margin-bottom: 0.5rem;
  color: var(--text-subtle);
}

.lb-list {
  list-style: none;
  margin: 0;
  padding: 0;
  max-height: 360px;
  overflow-y: auto;
}

.lb-row {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.6rem 0;
  border-bottom: 1px solid var(--border-subtle);
}

.lb-row:last-child {
  border-bottom: none;
}

.lb-rank {
  width: 28px;
  height: 28px;
  flex-shrink: 0;
  display: grid;
  place-items: center;
  border-radius: 50%;
  font-size: 0.8rem;
  font-weight: 700;
  background: var(--surface-raised);
  color: var(--text-muted);
}

.lb-rank-1 { background: rgba(234, 179, 8, 0.15);   color: #facc15; }
.lb-rank-2 { background: rgba(203, 213, 225, 0.12); color: #cbd5e1; }
.lb-rank-3 { background: rgba(217, 119, 6, 0.15);   color: #f59e0b; }

.lb-name {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.lb-score {
  font-weight: 700;
  font-variant-numeric: tabular-nums;   /* digits line up */
}

.p-16 {
  padding: var(--sp-16) !important;
}

@media (max-width: 768px) {
  .game-info-grid {
    grid-template-columns: 1fr;
  }
}
</style>
