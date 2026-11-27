/**
 * Clase VoiceAssistant
 * Asistente por voz accesible para personas mayores:
 * - Lee pasos y confirmaciones en voz alta (SpeechSynthesis)
 * - Escucha comandos simples (SpeechRecognition) con respaldo de comandos rápidos
 */
export class VoiceAssistant {
  constructor() {
    this.enabled = false;
    this.recognition = null;
    this.synth = window.speechSynthesis || null;
  }

  toggle(forceState = null) {
    this.enabled = forceState !== null ? Boolean(forceState) : !this.enabled;
    if (!this.enabled && this.synth) {
      this.synth.cancel();
    } else if (this.enabled) {
      this.speak('Asistente de voz activado. Elegí viajar ahora en Adaptado o programar un turno.');
    }
    return this.enabled;
  }

  speak(text) {
    if (!this.enabled || !this.synth || !text) {
      return;
    }
    try {
      this.synth.cancel();
      const utterance = new SpeechSynthesisUtterance(text);
      utterance.lang = 'es-AR';
      utterance.rate = 0.94; // Velocidad levemente pausada para mayor claridad auditiva
      this.synth.speak(utterance);
    } catch {
      // Silencioso si el navegador restringe síntesis sin gesto previo
    }
  }

  listen(onCommand, onError) {
    const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SpeechRec) {
      onError?.('Tu navegador no soporta dictado por micrófono; usá los botones rápidos de voz.');
      return;
    }

    try {
      this.recognition = new SpeechRec();
      this.recognition.lang = 'es-AR';
      this.recognition.interimResults = false;
      this.recognition.maxAlternatives = 1;

      this.recognition.onresult = (event) => {
        const transcript = event.results[0]?.[0]?.transcript || '';
        onCommand?.(transcript.toLowerCase());
      };

      this.recognition.onerror = () => {
        onError?.('No pudimos escuchar el micrófono. Probá con los comandos rápidos debajo.');
      };

      this.recognition.start();
    } catch {
      onError?.('Micrófono no disponible en este dispositivo.');
    }
  }
}
