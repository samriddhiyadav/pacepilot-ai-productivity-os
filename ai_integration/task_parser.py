#!/usr/bin/env python
"""
Task Parser - AI-powered task analysis and processing system

This script provides:
- Natural language task parsing
- Task priority classification
- Duration estimation
- Time suggestion extraction
"""

import json
import sys
import logging
from typing import Dict, Any, Optional
from transformers import pipeline, Pipeline

# Configure logging
logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s - %(name)s - %(levelname)s - %(message)s'
)
logger = logging.getLogger(__name__)

class TaskParser:
    """Main class for task parsing and analysis"""
    
    def __init__(self, config: Dict[str, Any]):
        """
        Initialize the TaskParser with configuration
        
        Args:
            config: Dictionary containing configuration parameters
                   (hf_task_model, hf_sentiment_model)
        """
        self.config = config
        self.nlp: Optional[Pipeline] = None
        self.sentiment: Optional[Pipeline] = None
        
        try:
            # Initialize NLP models
            self.nlp = pipeline(
                "text-classification",
                model=self.config.get('hf_task_model', 'distilbert-base-uncased')
            )
            self.sentiment = pipeline(
                "sentiment-analysis",
                model=self.config.get('hf_sentiment_model', 'distilbert-base-uncased')
            )
        except Exception as e:
            logger.error(f"Failed to initialize NLP models: {str(e)}")
            raise
    
    def parse_task(self, task_text: str) -> Dict[str, Any]:
        """
        Parse natural language task description
        
        Args:
            task_text: Natural language description of the task
            
        Returns:
            Dictionary containing parsed task components:
            - title: Cleaned task title
            - priority: Estimated priority (high/medium/low)
            - duration: Estimated duration in minutes
            - time_suggestion: Suggested time of day
            - sentiment: Emotional tone of the task
        """
        result = {
            'status': 'success',
            'task': {
                'title': task_text,
                'priority': 'medium',
                'duration': 30,  # Default duration in minutes
                'time_suggestion': 'afternoon',  # Default time
                'sentiment': 'neutral',
                'sentiment_score': 0.5
            },
            'error': None
        }
        
        try:
            # Clean and analyze the task text
            cleaned_text = self._clean_task_text(task_text)
            result['task']['title'] = cleaned_text
            
            # Analyze priority
            result['task']['priority'] = self._analyze_priority(cleaned_text)
            
            # Estimate duration
            result['task']['duration'] = self._estimate_duration(cleaned_text)
            
            # Extract time suggestion
            result['task']['time_suggestion'] = self._extract_time_suggestion(cleaned_text)
            
            # Analyze sentiment
            sentiment_result = self._analyze_sentiment(cleaned_text)
            result['task']['sentiment'] = sentiment_result['label']
            result['task']['sentiment_score'] = sentiment_result['score']
            
        except Exception as e:
            result['status'] = 'error'
            result['error'] = str(e)
            logger.error(f"Task parsing failed: {str(e)}")
        
        return result
    
    def _clean_task_text(self, text: str) -> str:
        """Clean and normalize task text"""
        # Basic cleaning - remove extra whitespace and normalize case
        cleaned = ' '.join(text.strip().split())
        return cleaned
    
    def _analyze_priority(self, text: str) -> str:
        """Determine task priority using NLP"""
        if not self.nlp:
            return 'medium'
            
        try:
            result = self.nlp(text[:512])  # Limit input size
            if any(r['label'] == 'URGENT' and r['score'] > 0.7 for r in result):
                return 'high'
            elif any(r['label'] == 'IMPORTANT' and r['score'] > 0.7 for r in result):
                return 'medium'
            return 'low'
        except Exception as e:
            logger.warning(f"Priority analysis failed: {str(e)}")
            return 'medium'
    
    def _estimate_duration(self, text: str) -> int:
        """Estimate task duration in minutes"""
        text_lower = text.lower()
        
        # Check for explicit duration mentions
        if 'minute' in text_lower:
            try:
                # Extract number before "minute" or "minutes"
                parts = text_lower.split('minute')[0].split()
                duration = int(parts[-1])
                return min(duration, 240)  # Cap at 4 hours
            except (ValueError, IndexError):
                pass
        
        # Estimate based on keywords
        duration_map = {
            'quick': 15,
            'short': 30,
            'long': 120,
            'brief': 20,
            'extended': 180
        }
        
        for keyword, duration in duration_map.items():
            if keyword in text_lower:
                return duration
                
        # Default duration
        return 30
    
    def _extract_time_suggestion(self, text: str) -> str:
        """Extract time suggestion from natural language"""
        text_lower = text.lower()
        if 'morning' in text_lower:
            return 'morning'
        elif 'afternoon' in text_lower:
            return 'afternoon'
        elif 'evening' in text_lower:
            return 'evening'
        elif 'night' in text_lower or 'late' in text_lower:
            return 'evening'
        return 'afternoon'  # Default
    
    def _analyze_sentiment(self, text: str) -> Dict[str, Any]:
        """Analyze emotional tone of the task"""
        if not self.sentiment:
            return {'label': 'neutral', 'score': 0.5}
            
        try:
            result = self.sentiment(text[:512])[0]  # Limit input size
            return {
                'label': result['label'].lower(),
                'score': result['score']
            }
        except Exception as e:
            logger.warning(f"Sentiment analysis failed: {str(e)}")
            return {'label': 'neutral', 'score': 0.5}

def validate_input(input_data: Dict[str, Any]) -> bool:
    """Validate input parameters"""
    required_fields = {
        'parse_task': ['task_text']
    }
    
    action = input_data.get('action')
    if action not in ['parse_task']:
        return False
    
    return all(field in input_data for field in required_fields[action])

def main():
    """Main entry point for the script"""
    try:
        # Parse input
        if len(sys.argv) < 2:
            print(json.dumps({'status': 'error', 'error': 'No input file provided'}))
            sys.exit(1)
            
        # Read input from file
        input_file = sys.argv[1]
        try:
            with open(input_file, 'r') as f:
                input_data = json.load(f)
        except Exception as e:
            print(json.dumps({'status': 'error', 'error': f'Failed to read input file: {str(e)}'}))
            sys.exit(1)
        
        # Validate input
        if not validate_input(input_data):
            print(json.dumps({'status': 'error', 'error': 'Invalid or missing parameters'}))
            sys.exit(1)
        
        # Initialize configuration
        config = {
            'hf_task_model': input_data.get('hf_task_model', 'distilbert-base-uncased'),
            'hf_sentiment_model': input_data.get('hf_sentiment_model', 'distilbert-base-uncased')
        }
        
        # Initialize parser and process request
        parser = TaskParser(config)
        action = input_data['action']
        
        if action == 'parse_task':
            result = parser.parse_task(input_data['task_text'])
        
        print(json.dumps(result))
        
    except Exception as e:
        logger.error(f"Unexpected error: {str(e)}")
        print(json.dumps({'status': 'error', 'error': 'Internal server error'}))
        sys.exit(1)

if __name__ == "__main__":
    main()